<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class FrameworkCatalogRestoredTest extends PanelTestCase
{
    public function test_original_framework_fallbacks_are_restored(): void
    {
        $this->app->setLocale('de');
        self::assertSame('The provided password is incorrect.', trans('auth.password'));
        $validator = Validator::make(['field' => false], ['field' => [Rule::anyOf([['integer:strict'], ['string']])]]);
        self::assertFalse($validator->passes());
        self::assertSame('The field field is invalid.', $validator->errors()->first('field'));
        $validator = Validator::make(['field' => 'unchanged'], ['field' => 'missing']);
        self::assertFalse($validator->passes());
        self::assertSame('The field field must be missing.', $validator->errors()->first('field'));
        self::assertFileDoesNotExist(resource_path('lang/de/validation.php'));
    }
}
