<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ResponsesDigest
 *
 * An email digest (App\Support\Connectors\Digests): the new responses since the last one, a line per form with a link
 * to it, busiest first.
 */
class ResponsesDigest extends Notification
{
    use Queueable;

    /**
     * @param  list<array{title: string, count: int, url: string}>  $forms
     */
    public function __construct(
        public string $digest,
        public CarbonInterface $since,
        public array $forms,
        public int $total,
        public int $moreForms = 0,
    ) {}

    /** Delivered by mail. */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** The email: the total, then each form's new responses. */
    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(trans_choice(':digest: :count new response|:digest: :count new responses', $this->total, ['count' => $this->total, 'digest' => $this->digest]))
            ->greeting($this->digest)
            ->line(trans_choice(':count new response since :date.|:count new responses since :date.', $this->total, ['count' => $this->total, 'date' => $this->since->setTimezone(config('app.timezone'))->format('j M Y, H:i')]));

        foreach ($this->forms as $form) {
            $mail->line('['.$form['title'].']('.$form['url'].'): '.trans_choice(':count response|:count responses', $form['count'], ['count' => $form['count']]));
        }
        if ($this->moreForms > 0) {
            $mail->line(trans_choice('And :count more form.|And :count more forms.', $this->moreForms, ['count' => $this->moreForms]));
        }

        return $mail->line(__('An admin set up this digest under Integrations; ask them to change who gets it.'));
    }
}
