<?php

declare(strict_types=1);

final class BaselineTest extends PanelTestCase
{
    public function test_original_password_email_is_english(): void
    {
        $this->app->setLocale('en');
        $email = $this->send($this->user('en'), new Pterodactyl\Notifications\SendPasswordReset('baseline-token'));
        self::assertSame('Reset Password', $email->getSubject());
        self::assertStringContainsString('password reset request', $email->getHtmlBody());
        self::assertStringContainsString('baseline-token', $email->getTextBody());
        self::assertSame('joerg+test@example.test', $email->getTo()[0]->getAddress());
    }

    public function test_original_language_and_catalog(): void
    {
        self::assertArrayHasKey('en', $this->user('en')->getAvailableLanguages());
        self::assertSame('Password', trans('strings.password', [], 'en'));
    }
}
