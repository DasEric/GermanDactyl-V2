<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Pterodactyl\Http\Requests\Concerns\ValidatesNodeAcceptsEgg;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Tag;

final class NodeTagRequestFixture extends Request
{
    use ValidatesNodeAcceptsEgg;

    public function check(Validator $validator, Node $node, Egg $egg): void
    {
        $this->validateNodeAcceptsEgg($validator, 'node_id', $node, $egg);
    }
}

final class NodeTagTranslationTest extends PanelTestCase
{
    public function test_german_error_keeps_names_and_exposes_a_language_independent_rule(): void
    {
        $validator = $this->validation('de');
        self::assertFalse($validator->passes());
        $response = ApiErrorResponse::validation(new ValidationException($validator));
        $error = $response->getData(true)['errors'][0];
        self::assertSame('Node English <name> akzeptiert nur Eggs mit den Tags Custom English <tag>.', $error['detail']);
        self::assertSame('node_id', $error['meta']['source_field']);
        self::assertSame('node_accepts_egg', $error['meta']['rule']);
        self::assertSame(422, $response->getStatusCode());
    }

    public function test_english_message_remains_compatible(): void
    {
        $validator = $this->validation('en');
        self::assertFalse($validator->passes());
        self::assertSame('Node English <name> only accepts eggs tagged Custom English <tag>.', $validator->errors()->first('node_id'));
    }

    public function test_matching_tags_and_explicit_override_keep_their_original_behavior(): void
    {
        self::assertTrue($this->validation('de', matching: true)->passes());
        self::assertTrue($this->validation('de', ignoreTags: true)->passes());
        self::assertFalse($this->validation('de')->passes());
    }

    private function validation(string $language, bool $ignoreTags = false, bool $matching = false): Validator
    {
        $this->app->setLocale($language);
        $tag = new Tag;
        $tag->forceFill(['id' => 77, 'name' => 'Custom English <tag>', 'slug' => 'custom-english']);
        $node = new Node(['name' => 'Node English <name>']);
        $node->setRelation('eggTags', new Collection([$tag]));
        $egg = new Egg;
        $egg->setRelation('tags', new Collection($matching ? [$tag] : []));
        $request = new NodeTagRequestFixture(['ignore_tags' => $ignoreTags]);
        $validator = $this->app['validator']->make(['node_id' => 3], ['node_id' => 'required|integer']);
        $validator->after(fn (Validator $validator) => $request->check($validator, $node, $egg));

        return $validator;
    }
}
