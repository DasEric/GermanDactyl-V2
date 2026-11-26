<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PragmaRX\Google2FA\Google2FA;
use Pterodactyl\Actions\Api\CreateAccountApiKey;
use Pterodactyl\Actions\Users\ToggleTwoFactor;
use Pterodactyl\Contracts\Users\SetsUpTwoFactor;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Http\Controllers\Api\Admin\Settings\MailController;
use Pterodactyl\Http\Controllers\Api\Client\TwoFactorController;
use Pterodactyl\Http\Requests\Api\Admin\Settings\UpdateMailSettingsRequest;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\User;
use Pterodactyl\Validation\Concerns\ValidatesAllowedIps;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class AccountSettingsRestoredTest extends PanelTestCase
{
    public function test_original_account_and_settings_messages_are_restored(): void
    {
        $this->app->setLocale('de');
        $probe = new class
        {
            use ValidatesAllowedIps {
                validateAllowedIps as public inspect;
            }
        };
        $validator = Validator::make(['allowed_ips' => [false, 'bad :ip']], []);
        $probe->inspect($validator);
        self::assertSame(['allowed_ips.0' => ['The IP address or CIDR range must be a string.'], 'allowed_ips.1' => ['"bad :ip" is not a valid IP address or CIDR range.']], $validator->errors()->toArray());
        $kernel = $this->createMock(Kernel::class);
        $kernel->expects(self::never())->method('call');
        $setup = $this->createMock(SetsUpTwoFactor::class);
        $setup->expects(self::never())->method('setup');
        $google = $this->createMock(Google2FA::class);
        $google->expects(self::never())->method('verifyKey');
        $user = new User(['use_totp' => true, 'totp_secret' => Crypt::encrypt(['unchanged'])]);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);
        foreach ([
            [fn () => ApiKey::getPrefixForType(0), InvalidArgumentException::class, 'Unsupported API key type [0].'],
            [fn () => (new MailController)(new UpdateMailSettingsRequest, $kernel), DisplayException::class, 'This feature is only available if SMTP is the selected email driver for the Panel.'],
            [fn () => (new TwoFactorController)->index($request, $setup), BadRequestHttpException::class, 'Two-factor authentication is already enabled on this account.'],
            [fn () => (new ToggleTwoFactor($google))->toggle($user, '123456'), UnexpectedValueException::class, 'The decrypted two-factor secret must be a string.'],
        ] as [$call, $class, $message]) {
            try {
                $call();
                self::fail('Expected original rejection.');
            } catch (Throwable $error) {
                self::assertInstanceOf($class, $error);
                self::assertSame($message, $error->getMessage());
            }
        }
        self::assertSame('germandactyl_test', DB::connection()->getDatabaseName());
        DB::beginTransaction();
        try {
            $user = User::factory()->create();
            ApiKey::factory()->count(25)->for($user)->create(['key_type' => ApiKey::TYPE_ACCOUNT]);
            try {
                (new CreateAccountApiKey)->create($user, 'Original', null);
                self::fail('Expected original account limit.');
            } catch (DisplayException $error) {
                self::assertSame('You have reached the account limit for number of API keys.', $error->getMessage());
                self::assertSame(400, $error->getStatusCode());
            }
            self::assertSame(25, $user->apiKeys()->count());
        } finally {
            DB::rollBack();
        }
    }
}
