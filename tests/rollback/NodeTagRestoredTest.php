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

final class RestoredNodeTagRequestFixture extends Request
{
    use ValidatesNodeAcceptsEgg;

    public function check(Validator $validator, Node $node, Egg $egg): void
    {
        $this->validateNodeAcceptsEgg($validator, 'node_id', $node, $egg);
    }
}

final class NodeTagRestoredTest extends PanelTestCase
{
    public function test_original_message_and_rule_metadata_are_restored(): void
    {
        $this->app->setLocale('de');
        $tag = new Tag;
        $tag->forceFill(['id' => 77, 'name' => 'Custom English <tag>', 'slug' => 'custom-english']);
        $node = new Node(['name' => 'Node English <name>']);
        $node->setRelation('eggTags', new Collection([$tag]));
        $egg = new Egg;
        $egg->setRelation('tags', new Collection);
        $request = new RestoredNodeTagRequestFixture;
        $validator = $this->app['validator']->make(['node_id' => 3], ['node_id' => 'required|integer']);
        $validator->after(fn (Validator $validator) => $request->check($validator, $node, $egg));

        self::assertFalse($validator->passes());
        $response = ApiErrorResponse::validation(new ValidationException($validator));
        $error = $response->getData(true)['errors'][0];
        self::assertSame('Node English <name> only accepts eggs tagged Custom English <tag>.', $error['detail']);
        self::assertSame('node_id', $error['meta']['source_field']);
        self::assertSame('', $error['meta']['rule']);
        self::assertSame(422, $response->getStatusCode());
    }
}
