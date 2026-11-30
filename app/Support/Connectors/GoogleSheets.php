<?php

namespace App\Support\Connectors;

use App\Models\Connector;
use App\Models\Form;
use App\Models\Submission;
use App\Support\Settings;
use App\Support\SurveyAnswers;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * GoogleSheets
 *
 * Google Sheets connectors (Connector::SHEETS): an admin connects a Google account through the install's own Google
 * app (Admin › Settings › Connectors: its client id and secret), a spreadsheet is made in that account, and each new
 * response to a followed form is added as a row on the form's own tab (a header row of its questions, new questions
 * added as columns at the end). Only the drive.file scope is asked for: the app reaches the spreadsheets it made and
 * nothing else in the account. The refresh token is kept encrypted (Connector::secrets).
 *   GoogleSheets::configured()                         whether the install has a Google app
 *   GoogleSheets::authUrl($state)                      where an admin goes to connect an account
 *   GoogleSheets::connect($connector, $code)           finishes connecting: the account, and a spreadsheet
 *   GoogleSheets::append($connector, $form, $responses)
 */
class GoogleSheets
{
    /** What the app asks Google for: who the account is, and the files it makes. */
    const SCOPES = ['openid', 'email', 'https://www.googleapis.com/auth/drive.file'];

    /** Google's addresses. */
    const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    const SHEETS_URL = 'https://sheets.googleapis.com/v4/spreadsheets';

    /** The first two columns, before the questions. */
    const FIXED_COLUMNS = ['_response', '_submitted'];

    /** Whether the install has a Google app (Admin › Settings › Connectors). */
    public static function configured(): bool
    {
        return filled(Settings::get('google.client_id')) && filled(Settings::get('google.client_secret'));
    }

    /** Where Google sends the admin back once they've allowed it; registered in the Google app. */
    public static function redirectUri(): string
    {
        return route('connectors.google.callback');
    }

    /** Where an admin goes to connect a Google account. */
    public static function authUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => Settings::get('google.client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /**
     * Finishes connecting: trades the code for the account's tokens, and makes the connector's spreadsheet in it the
     * first time (connecting again keeps the spreadsheet).
     *
     * @throws RuntimeException when Google refuses
     */
    public static function connect(Connector $connector, string $code): void
    {
        $tokens = self::token(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::redirectUri()]);
        if (blank($tokens['refresh_token'] ?? null)) {
            throw new RuntimeException(__('Google didn\'t give lasting access. Connect again and allow every permission asked for.'));
        }

        $connector->secrets = ['refresh_token' => $tokens['refresh_token']];
        $connector->settings = [...($connector->settings ?? []), 'account' => self::emailFrom($tokens['id_token'] ?? null)];
        Cache::put(self::accessKey($connector), $tokens['access_token'], now()->addSeconds(max(60, (int) ($tokens['expires_in'] ?? 3600) - 300)));

        if (! $connector->setting('spreadsheet_id')) {
            $sheet = self::request($connector, 'post', self::SHEETS_URL, ['properties' => ['title' => $connector->name]])->json();
            $connector->settings = [...$connector->settings, 'spreadsheet_id' => $sheet['spreadsheetId'], 'spreadsheet_url' => $sheet['spreadsheetUrl']];
            // its first tab is replaced by the forms' own as they come in
            $connector->forms()->newPivotStatement()->where('connector_id', $connector->id)->update(['state' => null]);
        }
        $connector->error = null;
        $connector->save();
    }

    /**
     * Adds the responses as rows on the form's tab, making the tab (and adding columns for new questions) first.
     *
     * @param  iterable<Submission>  $responses
     *
     * @throws RuntimeException when Google refuses
     */
    public static function append(Connector $connector, Form $form, iterable $responses): void
    {
        Cache::lock("sheets:{$connector->id}:{$form->id}", 60)->block(30, function () use ($connector, $form, $responses) {
            $questions = collect(SurveyAnswers::questions($form->content))->keyBy('name');
            $state = self::tab($connector, $form, $questions->all());

            $rows = [];
            foreach ($responses as $response) {
                $row = [];
                foreach ($state['columns'] as $column) {
                    $row[] = match ($column) {
                        '_response' => $response->reference,
                        '_submitted' => $response->created_at->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                        default => SurveyAnswers::format($response->data[$column] ?? null, $questions[$column] ?? null),
                    };
                }
                $rows[] = $row;
            }
            if ($rows) {
                self::request($connector, 'post', self::SHEETS_URL.'/'.$connector->setting('spreadsheet_id').'/values/'.rawurlencode(self::range($state['title'])).':append?'.http_build_query([
                    'valueInputOption' => 'RAW',
                    'insertDataOption' => 'INSERT_ROWS',
                ]), ['values' => $rows]);
            }
        });
    }

    /**
     * The form's tab: made with its header row the first time (or again, if someone deleted it), and its header
     * widened with any question added since.
     *
     * @param  array<string, array{title: string}>  $questions
     * @return array{sheet_id: int, title: string, columns: list<string>}
     */
    private static function tab(Connector $connector, Form $form, array $questions): array
    {
        $pivot = $connector->forms()->newPivotStatement()->where('connector_id', $connector->id)->where('form_id', $form->id);
        $state = json_decode((string) $pivot->value('state'), true) ?: null;
        $spreadsheet = self::SHEETS_URL.'/'.$connector->setting('spreadsheet_id');

        if ($state && ! self::tabExists($connector, $state['sheet_id'])) {
            $state = null;
        }
        if (! $state) {
            $title = self::tabTitle($form);
            $reply = self::request($connector, 'post', $spreadsheet.':batchUpdate', ['requests' => [['addSheet' => ['properties' => ['title' => $title]]]]])->json();
            $state = ['sheet_id' => $reply['replies'][0]['addSheet']['properties']['sheetId'], 'title' => $title, 'columns' => self::FIXED_COLUMNS];
        }

        $added = array_values(array_diff(array_keys($questions), $state['columns']));
        if ($added || count($state['columns']) === count(self::FIXED_COLUMNS)) {
            $state['columns'] = [...$state['columns'], ...$added];
            $header = array_map(fn (string $column) => match ($column) {
                '_response' => __('Response'),
                '_submitted' => __('Submitted'),
                default => $questions[$column]['title'] ?? $column,
            }, $state['columns']);
            self::request($connector, 'put', $spreadsheet.'/values/'.rawurlencode(self::range($state['title'])).'?valueInputOption=RAW', ['values' => [$header]]);
        }

        if ($pivot->exists()) {
            $pivot->update(['state' => json_encode($state)]);
        } else {
            $connector->forms()->attach($form->id, ['state' => json_encode($state)]);
        }

        return $state;
    }

    /** Whether the spreadsheet still has the tab. */
    private static function tabExists(Connector $connector, int $sheetId): bool
    {
        $sheets = self::request($connector, 'get', self::SHEETS_URL.'/'.$connector->setting('spreadsheet_id').'?fields=sheets.properties.sheetId')->json('sheets', []);

        return in_array($sheetId, array_column(array_column($sheets, 'properties'), 'sheetId'), true);
    }

    /** A tab name for the form: its title, made safe and unique with its id. */
    private static function tabTitle(Form $form): string
    {
        $title = trim(preg_replace('/[\[\]\*\?\/\\\\:\']+/', ' ', $form->title));

        return Str::limit($title !== '' ? $title : __('Form'), 80, '').' ('.substr($form->hash, 0, 6).')';
    }

    /** A tab's first cell, quoted for a range. */
    private static function range(string $title): string
    {
        return "'".str_replace("'", "''", $title)."'!A1";
    }

    /**
     * A call to Google with the account's access token; a refused token is refreshed once.
     *
     * @throws RuntimeException
     */
    private static function request(Connector $connector, string $method, string $url, array $body = []): Response
    {
        $send = fn () => Http::withToken(self::accessToken($connector))->acceptJson()->timeout(20)->{$method}($url, $body);
        $response = $send();
        if ($response->status() === 401) {
            Cache::forget(self::accessKey($connector));
            $response = $send();
        }
        if ($response->failed()) {
            throw new RuntimeException(__('Google said: :error', ['error' => $response->json('error.message') ?? $response->reason()]));
        }

        return $response;
    }

    /** A current access token for the account, from its refresh token. */
    private static function accessToken(Connector $connector): string
    {
        return Cache::get(self::accessKey($connector)) ?? (function () use ($connector) {
            $refresh = $connector->secrets['refresh_token'] ?? null;
            if (! $refresh) {
                throw new RuntimeException(__('No Google account is connected.'));
            }
            $tokens = self::token(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);
            Cache::put(self::accessKey($connector), $tokens['access_token'], now()->addSeconds(max(60, (int) ($tokens['expires_in'] ?? 3600) - 300)));

            return $tokens['access_token'];
        })();
    }

    /**
     * A call to Google's token address with the install's app.
     *
     * @return array<string, mixed>
     */
    private static function token(array $grant): array
    {
        try {
            return Http::asForm()->acceptJson()->timeout(20)->post(self::TOKEN_URL, [
                ...$grant,
                'client_id' => Settings::get('google.client_id'),
                'client_secret' => Settings::get('google.client_secret'),
            ])->throw()->json();
        } catch (RequestException $exception) {
            $error = $exception->response->json('error');
            throw new RuntimeException($error === 'invalid_grant'
                ? __('Google access was withdrawn or has lapsed. Connect the account again.')
                : __('Google refused the sign-in: :error', ['error' => $exception->response->json('error_description') ?? $error ?? $exception->getMessage()]));
        }
    }

    /** The account's address, from the ID token Google just gave (straight from Google, so its claims are read as they are). */
    private static function emailFrom(?string $idToken): ?string
    {
        $payload = $idToken ? explode('.', $idToken)[1] ?? null : null;
        $claims = $payload ? json_decode(base64_decode(strtr($payload, '-_', '+/')), true) : null;

        return is_array($claims) ? ($claims['email'] ?? null) : null;
    }

    /** Where the account's access token is cached. */
    private static function accessKey(Connector $connector): string
    {
        return "sheets-token:{$connector->hash}";
    }
}
