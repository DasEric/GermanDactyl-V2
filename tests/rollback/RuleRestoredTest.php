<?php

declare(strict_types=1);

use Illuminate\Contracts\Validation\ValidationRule;
use Pterodactyl\Rules\Fqdn;
use Pterodactyl\Rules\NotInPathHierarchy;
use Pterodactyl\Rules\UserEmail;
use Pterodactyl\Rules\ValidExtensionSettingType;

final class RuleRestoredTest extends PanelTestCase
{
    public function test_original_validation_messages_and_absent_catalogs_are_restored(): void
    {
        $this->app->setLocale('de');
        $cases = [
            [new UserEmail, '-user@example.test', 'The :attribute must not start with a dash.'],
            [Fqdn::make('scheme')->setData(['scheme' => 'https']), '192.0.2.1', 'The :attribute must not be an IP address when HTTPS is enabled.'],
            [new NotInPathHierarchy(['/etc/pterodactyl']), '/etc/pterodactyl/config', 'The field path cannot be or reside within [/etc/pterodactyl].'],
            [new ValidExtensionSettingType('number'), '12', 'The :attribute must be a number.'],
        ];
        foreach ($cases as [$rule, $input, $expected]) {
            self::assertInstanceOf(ValidationRule::class, $rule);
            $errors = [];
            $rule->validate('field', $input, function (string $message) use (&$errors): void {
                $errors[] = $message;
            });
            self::assertSame([$expected], $errors);
        }
        self::assertFileDoesNotExist(resource_path('lang/en/rules.php'));
        self::assertFileDoesNotExist(resource_path('lang/de/rules.php'));
    }
}
