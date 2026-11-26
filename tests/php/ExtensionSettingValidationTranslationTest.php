<?php

declare(strict_types=1);

use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Rules\ValidExtensionSettings;
use Pterodactyl\Services\Extensions\ExtensionSettingValueGuard as Guard;

final class ExtensionSettingValidationTranslationTest extends PanelTestCase
{
    public function test_guard_messages_change_language_without_changing_exception_type(): void
    {
        $deep = array_reduce(range(1, 11), fn ($value) => [$value], 'leaf');
        $cases = [
            [fn () => Guard::decode('5', true), 'Encrypted extension settings must be strings.', 'Verschlüsselte Erweiterungseinstellungen müssen Zeichenfolgen sein.'],
            [fn () => Guard::assertValue(new stdClass), 'Extension setting values must be JSON scalars or arrays.', 'Werte von Erweiterungseinstellungen müssen skalare JSON-Werte oder Arrays sein.'],
            [fn () => Guard::assertValue($deep), 'Extension setting values may be nested at most 10 levels.', 'Werte von Erweiterungseinstellungen dürfen höchstens 10 Ebenen tief verschachtelt sein.'],
            [fn () => Guard::assertValues('settings'), 'Extension settings must be an object.', 'Erweiterungseinstellungen müssen als Objekt vorliegen.'],
            [fn () => Guard::assertValues([true]), 'Extension setting names must be strings.', 'Namen von Erweiterungseinstellungen müssen Zeichenfolgen sein.'],
            [fn () => Guard::fieldValue(['nested' => 'value']), 'Extension field values must be strings, numbers, booleans, null, or lists of them.', 'Erweiterungsfeldwerte müssen Zeichenfolgen, Zahlen, Wahrheitswerte, null oder Listen dieser Werte sein.'],
            [fn () => Guard::fieldValues('fields'), 'Extension field values must be an array keyed by field name.', 'Erweiterungsfeldwerte müssen als Array mit Feldnamen als Schlüsseln vorliegen.'],
            [fn () => Guard::fieldValues([false]), 'Extension field names must be strings.', 'Erweiterungsfeldnamen müssen Zeichenfolgen sein.'],
            [fn () => Guard::validationRules('required'), 'Extension field rules must be an array keyed by field name.', 'Regeln für Erweiterungsfelder müssen als Array mit Feldnamen als Schlüsseln vorliegen.'],
            [fn () => Guard::validationRules(['required']), 'Extension field rules must be keyed by field name.', 'Regeln für Erweiterungsfelder müssen Feldnamen als Schlüssel verwenden.'],
            [fn () => Guard::stringMap('messages'), 'Extension field attributes and messages must be an array of strings.', 'Attribute und Meldungen für Erweiterungsfelder müssen als Array aus Zeichenfolgen vorliegen.'],
            [fn () => Guard::stringMap(['label' => false]), 'Extension field attributes and messages must be an array of strings.', 'Attribute und Meldungen für Erweiterungsfelder müssen als Array aus Zeichenfolgen vorliegen.'],
            [fn () => Guard::assertFrontendType('12', 'number'), 'Extension frontend setting does not match its declared number type.', 'Die Frontend-Einstellung der Erweiterung entspricht nicht ihrem deklarierten Typ number.'],
            [fn () => Guard::validationRules(['key' => [new stdClass]]), 'Extension field rules must be rule strings, rule objects or closures.', 'Regeln für Erweiterungsfelder müssen Regelzeichenfolgen, Regelobjekte oder Closures sein.'],
        ];
        foreach (['en' => 1, 'de' => 2] as $language => $index) {
            $this->app->setLocale($language);
            foreach ($cases as $case) {
                try {
                    $case[0]();
                    self::fail('Expected invalid setting to be rejected.');
                } catch (UnexpectedValueException $error) {
                    self::assertSame(UnexpectedValueException::class, $error::class);
                    self::assertSame($case[$index], $error->getMessage());
                }
            }
        }
    }

    public function test_validation_rule_keeps_error_key_status_and_success_semantics(): void
    {
        foreach (['de' => 'Namen von Erweiterungseinstellungen müssen Zeichenfolgen sein.', 'en' => 'Extension setting names must be strings.'] as $language => $message) {
            $this->app->setLocale($language);
            $validator = Validator::make(['settings' => [true]], ['settings' => [new ValidExtensionSettings]]);
            try {
                $validator->validate();
                self::fail('Expected validation failure.');
            } catch (ValidationException $error) {
                self::assertSame(422, $error->status);
                self::assertSame(['settings' => [$message]], $error->errors());
            }
            $valid = ['English key' => ['English value', 1, 1.5, null, true]];
            self::assertSame(['settings' => $valid], Validator::make(['settings' => $valid], ['settings' => [new ValidExtensionSettings]])->validate());
        }
    }

    public function test_valid_values_need_no_translation_lookup_and_retain_original_values(): void
    {
        $original = $this->app->make('translator');
        $translator = $this->createMock(Translator::class);
        $translator->expects(self::never())->method('get');
        $this->app->instance('translator', $translator);
        try {
            $values = ['English key' => ['English value', 1, 1.5, false, null]];
            Guard::assertValues($values);
            self::assertSame($values, Guard::fieldValues($values));
            self::assertSame([], Guard::fieldValue([]));
            self::assertSame(null, Guard::fieldValue(null));
            self::assertSame(['enabled' => true], Guard::decode('{"enabled":true}'));
            $closure = fn () => null;
            $rules = ['English field' => ['required', $closure]];
            self::assertSame($rules, Guard::validationRules($rules));
            self::assertSame(['English field' => 'English message'], Guard::stringMap(['English field' => 'English message']));
            $depth10 = array_reduce(range(1, 10), fn ($value) => [$value], 'leaf');
            Guard::assertValue($depth10);
            foreach (['string' => 'text', 'number' => 1.5, 'boolean' => false, 'array' => [], 'object' => ['key' => 'value'], 'null' => null, 'json' => ['any' => null]] as $type => $value) {
                Guard::assertFrontendType($value, $type);
            }
            self::assertSame('#aabbcc88', Guard::color(' #AABBCC88 '));
            self::assertSame("a\nb\nc", Guard::text("a\r\nb\rc"));
            self::assertSame(['b', 2], Guard::choices(['2', 'b', 'b', 'other'], ['a', 'b', 2]));
            self::assertTrue(Guard::fitsField('toggle', false));
            self::assertFalse(Guard::fitsField('toggle', 'false'));
        } finally {
            $this->app->instance('translator', $original);
        }
    }

    public function test_encrypted_storage_round_trip_is_unaffected_in_both_languages(): void
    {
        foreach (['de', 'en'] as $language) {
            $this->app->setLocale($language);
            $secret = ['English key' => 'untranslated-secret'];
            $encoded = Guard::encode($secret, true);
            self::assertStringNotContainsString('untranslated-secret', $encoded);
            self::assertSame($secret, Guard::decode($encoded, true));
        }
    }
}
