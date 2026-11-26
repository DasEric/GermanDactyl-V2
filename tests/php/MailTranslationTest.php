<?php

declare(strict_types=1);

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Notifications\AccountCreated;
use Pterodactyl\Notifications\AddedToServer;
use Pterodactyl\Notifications\MailTested;
use Pterodactyl\Notifications\RemovedFromServer;
use Pterodactyl\Notifications\SendPasswordReset;
use Pterodactyl\Notifications\ServerInstalled;

final class MailTranslationTest extends PanelTestCase
{
    public static function cases(): array
    {
        return [
            ['account', 'Dein Konto wurde erstellt', 'Konto einrichten'],
            ['account-without-token', 'Dein Konto wurde erstellt', 'Benutzername: joerg'],
            ['added', 'Du wurdest zu einem Server hinzugefügt', 'Server öffnen'],
            ['removed', 'Dein Serverzugriff wurde entfernt', 'Panel öffnen'],
            ['reset', 'Passwort zurücksetzen', 'Passwort zurücksetzen'],
            ['installed', 'Dein Server ist einsatzbereit', 'Anmelden und loslegen'],
            ['test', 'Pterodactyl-Testnachricht', 'Der Versand funktioniert!'],
        ];
    }

    #[DataProvider('cases')]
    public function test_german_subject_html_and_text_use_recipient_language(string $kind, string $subject, string $text): void
    {
        $this->app->setLocale('en');
        $email = $this->send($this->user('de'), $this->notification($kind));
        self::assertSame($subject, $email->getSubject());
        self::assertStringContainsString($text, $email->getHtmlBody());
        self::assertStringContainsString($text, $email->getTextBody());
        self::assertStringContainsString('Viele Grüße', $email->getHtmlBody());
        self::assertStringContainsString('Viele Grüße', $email->getTextBody());
        self::assertStringContainsString('Alle Rechte vorbehalten.', $email->getHtmlBody());
        self::assertStringContainsString('lang="de"', $email->getHtmlBody());
        self::assertStringNotContainsString('<b>Server</b>', $email->getHtmlBody());
        self::assertSame('en', $this->app->getLocale(), 'Notification locale must not leak to later work.');
        self::assertSame('joerg+test@example.test', $email->getTo()[0]->getAddress());
    }

    public function test_password_reset_url_token_and_email_are_unchanged(): void
    {
        $email = $this->send($this->user('de'), $this->notification('reset'));
        self::assertStringContainsString('/auth/password/reset/test-token?email=joerg%2Btest%40example.test', $email->getTextBody());
        self::assertStringContainsString('Falls die Schaltfläche', $email->getHtmlBody());
    }

    public function test_account_with_password_has_no_setup_link(): void
    {
        $email = $this->send($this->user('de'), $this->notification('account-without-token'));
        self::assertStringNotContainsString('/auth/password/reset/', $email->getHtmlBody());
        self::assertStringNotContainsString('Konto einrichten', $email->getTextBody());
    }

    public function test_english_recipient_remains_english_on_german_panel(): void
    {
        $this->app->setLocale('de');
        $email = $this->send($this->user('en'), $this->notification('reset'));
        self::assertSame('Reset Password', $email->getSubject());
        self::assertStringContainsString('Regards,', $email->getHtmlBody());
        self::assertSame('de', $this->app->getLocale());
    }

    public function test_on_demand_admin_mail_uses_explicit_language(): void
    {
        $this->app->setLocale('en');
        $recipient = (new AnonymousNotifiable)->route('mail', 'admin@example.test');
        $email = $this->send($recipient, $this->notification('test')->locale('de'));
        self::assertSame('Pterodactyl-Testnachricht', $email->getSubject());
        self::assertSame('admin@example.test', $email->getTo()[0]->getAddress());
    }

    public function test_queued_password_reset_keeps_language_and_notification_identity(): void
    {
        Queue::fake();
        $user = $this->user('de');
        $user->notify(new SendPasswordReset('queued-token'));
        Queue::assertPushed(SendQueuedNotifications::class, 1);
        Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job): bool {
            $this->app->setLocale('en');
            $job->handle($this->app->make(Illuminate\Notifications\ChannelManager::class));
            $email = Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
            self::assertSame('Passwort zurücksetzen', $email->getSubject());
            self::assertStringContainsString('queued-token', $email->getTextBody());
            self::assertSame('en', $this->app->getLocale());

            return true;
        });
    }

    private function notification(string $kind): Notification
    {
        $user = $this->user('de');
        if ($kind === 'installed') {
            $notification = new ServerInstalled;
            $notification->user = $user;
            $notification->server = new Server(['name' => 'Überleben <b>Server</b>']);

            return $notification;
        }

        return match ($kind) {
            'account' => new AccountCreated($user, 'test-token'),
            'account-without-token' => new AccountCreated($user),
            'added' => new AddedToServer(['user' => 'Jörg', 'name' => 'Überleben <b>Server</b>', 'uuidShort' => 'abcd1234']),
            'removed' => new RemovedFromServer(['user' => 'Jörg', 'name' => 'Überleben <b>Server</b>']),
            'reset' => new SendPasswordReset('test-token'),
            'test' => new MailTested($user),
        };
    }
}
