<?php

declare(strict_types=1);

$panel = getenv('PANEL_ROOT') ?: dirname(__DIR__, 2).'/.work/panel';
require $panel.'/vendor/autoload.php';

abstract class PanelTestCase extends Illuminate\Foundation\Testing\TestCase
{
    public function createApplication(): Illuminate\Foundation\Application
    {
        $panel = getenv('PANEL_ROOT') ?: dirname(__DIR__, 2).'/.work/panel';
        $app = require $panel.'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $app['config']->set('mail.default', 'array');
        $app['config']->set('mail.from.address', 'panel@example.test');
        $app['config']->set('app.name', 'GermanDactyl Test');
        $app['config']->set('queue.default', 'sync');

        return $app;
    }

    protected function user(string $language): Pterodactyl\Models\User
    {
        return new Pterodactyl\Models\User([
            'username' => 'joerg', 'name_first' => 'Jörg', 'name_last' => 'Müller',
            'email' => 'joerg+test@example.test', 'language' => $language,
        ]);
    }

    protected function send(object $recipient, Illuminate\Notifications\Notification $notification): Symfony\Component\Mime\Email
    {
        Illuminate\Support\Facades\Notification::sendNow($recipient, $notification);

        return Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    }
}
