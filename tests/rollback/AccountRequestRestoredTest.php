<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Actions\Users\UpdateUserEmail;
use Pterodactyl\Contracts\Users\UpdatesUsers;
use Pterodactyl\Http\Middleware\Api\IsValidJson;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class AccountRequestRestoredTest extends PanelTestCase
{
    public function test_original_email_throttle_argument_bug_and_json_message_are_restored(): void
    {
        $this->app->setLocale('en');
        $user = $this->user('en');
        $user->uuid = 'gdv2-restored-throttle';
        $key = 'user:update-email:'.$user->uuid;
        RateLimiter::clear($key);
        $updates = $this->createMock(UpdatesUsers::class);
        $updates->expects(self::never())->method('update');
        try {
            for ($i = 0; $i < 3; $i++) {
                RateLimiter::hit($key, 86400);
            }
            try {
                (new UpdateUserEmail($updates))->update($user, 'new@example.test');
                self::fail('Original throttle was not enforced.');
            } catch (TooManyRequestsHttpException $exception) {
                self::assertSame(429, $exception->getStatusCode());
                self::assertSame('', $exception->getMessage());
                self::assertSame('Your email address has been changed too many times today. Please try again later.', $exception->getHeaders()['Retry-After']);
            }
        } finally {
            RateLimiter::clear($key);
        }
        try {
            (new IsValidJson)->handle(Request::create('/api/probe', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{bad'), fn () => self::fail('Invalid JSON was accepted.'));
            self::fail('Original JSON parser did not reject the body.');
        } catch (BadRequestHttpException $exception) {
            self::assertSame(400, $exception->getStatusCode());
            self::assertSame('The JSON data passed in the request appears to be malformed: Syntax error', $exception->getMessage());
            self::assertInstanceOf(JsonException::class, $exception->getPrevious());
        }
        self::assertFileDoesNotExist(resource_path('lang/en/requests.php'));
        self::assertFileDoesNotExist(resource_path('lang/de/requests.php'));
    }
}
