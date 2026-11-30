<?php

namespace App\Providers;

use App\Http\Controllers\Api\V2\SignInController;
use App\Http\Middleware\LogApiRequest;
use App\Http\Middleware\ResolveApiWorkspace;
use App\Listeners\AuditSecurityEvents;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Support\Api\LlmsText;
use App\Support\AppName;
use App\Support\CurrentWorkspace;
use App\Support\MailSettings;
use App\Support\Workspaces;
use App\View\Components\AppLayout;
use App\View\Components\AuthLayout;
use App\View\Components\PublicLayout;
use Dedoc\Scramble\CacheableGenerator;
use Dedoc\Scramble\Scramble;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Laravel\Sanctum\Sanctum;

/**
 * AppServiceProvider
 *
 * App-wide bindings, components, pagination view, gates and the route files.
 */
class AppServiceProvider extends ServiceProvider
{
    /** API calls each token may make a minute. */
    const API_PER_MINUTE = 120;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // one per request (or job), so the workspace never leaks from one to the next
        $this->app->scoped(CurrentWorkspace::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Blade::component('layout-app', AppLayout::class);
        Blade::component('layout-auth', AuthLayout::class);
        Blade::component('layout-public', PublicLayout::class);

        // @asset('assets/js/pc-core.js'): the file's URL with its last-changed time, so updates reach browsers at once
        Blade::directive('asset', fn (string $path) => "<?php echo e(App\Support\Assets::url({$path})); ?>");

        Paginator::defaultView('vendor.pagination.pc');
        Paginator::defaultSimpleView('vendor.pagination.pc');

        $this->defineGates();
        $this->routesRegistrar();

        // sign-ins and account security changes go in the audit trail
        Event::subscribe(AuditSecurityEvents::class);

        // the name and mail as an admin set them (Admin › Settings › General, Notifications), again before each queued job
        // so workers follow a change
        AppName::apply();
        MailSettings::apply();
        Queue::before(function () {
            AppName::apply();
            MailSettings::apply();
        });

        // API tokens with a public hash (App\Models\PersonalAccessToken)
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // zones' public links: roomy, since a school's respondents share one address and SurveyJS asks again for
        // every dropdown that depends on another answer; answers come from the published file, so they're cheap
        RateLimiter::for('zones', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));

        // the API: per token, so one busy integration doesn't slow the others
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(self::API_PER_MINUTE)
            ->by('token:'.($request->user()?->currentAccessToken()?->getKey() ?? $request->ip())));

        // the Collect app signing in: a few tries a minute per address (or code) and network
        RateLimiter::for('api-sign-in', fn (Request $request) => Limit::perMinute(5)
            ->by(Str::lower((string) ($request->input('email') ?? 'code')).'|'.$request->ip()));
    }

    /**
     * The route files besides routes/web.php (the public routes, loaded by bootstrap/app.php), each with its prefix and
     * middleware. Public so tests that change config the routes depend on can register them again.
     */
    public function routesRegistrar(): void
    {
        // signed in, (while email verification is on) with a confirmed address, and working in a workspace
        $member = array_values(array_filter([
            'web',
            'auth',
            Features::enabled(Features::emailVerification()) ? EnsureEmailIsVerified::redirectTo('auth.verify-email') : null,
            'workspace',
        ]));

        // sign in, sign up and the rest of the account flows
        Route::middleware('web')->prefix('auth')->group(base_path('routes/auth.php'));

        // the app: forms, spaces, profile, ...
        Route::middleware($member)->prefix('app')->group(base_path('routes/app.php'));

        // the Collect app signing in on a device, before it has a token
        Route::middleware('api')->prefix('api/v2/auth')->name('api.v2.auth.')->group(fn () => SignInController::routes());

        // the API: a token (personal or integration key), its workspace, its own rate limit, every call noted
        Route::middleware(['api', LogApiRequest::class, 'auth:sanctum', ResolveApiWorkspace::class, 'throttle:api'])
            ->prefix('api/v2')->name('api.v2.')->group(base_path('routes/api_v2.php'));

        // the API docs as one Markdown file for language models (llms.txt), beside the docs page and behind the same access
        Route::get('docs/api/llms.txt', fn (CacheableGenerator $generator) => response(
            LlmsText::from($generator(Scramble::getGeneratorConfig('default')), url('docs/api.json')),
            200,
            ['Content-Type' => 'text/markdown; charset=UTF-8'],
        ))->middleware(config('scramble.middleware'))->name('docs.api.llms');

        // no session or cookies: zones' public links
        Route::middleware('api')->prefix('api')->group(base_path('routes/api.php'));

        // the install's administration
        Route::middleware([...$member, 'can:admin'])->prefix('admin')->name('admin.')->group(base_path('routes/admin.php'));
    }

    /**
     * Abilities: add one per feature here and check it with @can in views, ->middleware('can:...') on routes, or
     * Gate::allows() in controllers. `admin` is the install's administrator (users.role_id); workspace abilities go by
     * the member's role in the current workspace (WorkspaceRole).
     */
    private function defineGates(): void
    {
        // with one workspace, the install admin can do anything; with multiple workspaces admin is an install-wide role
        // and gets no pass into other workspaces' data
        Gate::before(fn (User $user) => ! Workspaces::multiple() && $user->hasRole('admin') ? true : null);

        Gate::define('admin', fn (User $user) => $user->hasRole('admin'));

        // the API docs (/docs/api, Scramble): anyone signed in
        Gate::define('viewApiDocs', fn (User $user) => true);

        // the current workspace's members and settings: its Owner and Admins
        Gate::define('manage-workspace', function (User $user) {
            $workspace = app(CurrentWorkspace::class)->get();

            return $workspace !== null && (bool) $user->workspaceRole($workspace)?->canManageWorkspace();
        });
    }
}
