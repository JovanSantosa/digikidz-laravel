<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Arena\Construct;

use App\Services\Arena\Construct\ConstructEvents as E;
use App\Services\Arena\Construct\ConstructProject;
use App\Services\Arena\Construct\Sim\Engine;
use App\Services\Arena\Construct\Sim\Expression;
use Tests\TestCase;

final class ConstructEngineTest extends TestCase
{
    /**
     * @param  list<array<string, mixed>>  $events
     * @param  list<array<string, mixed>>  $boxes
     */
    private function engine(array $events, array $boxes = [['x' => 100, 'y' => 100]]): Engine
    {
        $instances = [];
        foreach ($boxes as $box) {
            $instances[] = ['type' => 'Kotak', 'w' => 40, 'h' => 40] + $box;
        }
        $project = new ConstructProject;
        $bytes = $project->write([
            'viewport' => [960, 540],
            'types' => ['Kotak' => ['plugin' => 'Sprite', 'art' => 'kotak', 'behaviors' => []]],
            'layouts' => [
                ['name' => 'L', 'width' => 960, 'height' => 540, 'sheet' => 'S', 'layers' => [['name' => 'Main', 'instances' => $instances]]],
                ['name' => 'L2', 'width' => 960, 'height' => 540, 'sheet' => 'S', 'layers' => [['name' => 'Main', 'instances' => []]]],
            ],
            'sheets' => [E::sheet('S', $events)],
        ], 'tes');
        $engine = new Engine($project->read($bytes));
        $engine->startLayout('L');

        return $engine;
    }

    public function test_wait_runs_the_remaining_actions_later(): void
    {
        $engine = $this->engine([
            E::variable('A', 0),
            E::block([E::onStart()], [E::set('A', 1), E::action('wait', 'System', ['seconds' => '1']), E::set('A', 2)]),
        ]);

        $engine->seconds(0.5);
        $this->assertEquals(1, $engine->vars['A']);
        $engine->seconds(0.7);
        $this->assertEquals(2, $engine->vars['A']);
    }

    public function test_every_x_seconds_and_trigger_once(): void
    {
        $engine = $this->engine([
            E::variable('N', 0),
            E::variable('Once', 0),
            E::block([E::everySeconds(0.5)], [E::add('N', 1)]),
            E::block([E::condition('trigger-once-while-true', 'System'), E::compare('N', E::GREATER_OR_EQUAL, 1)], [E::add('Once', 1)]),
        ]);

        $engine->seconds(2.05);
        $this->assertEquals(4, $engine->vars['N']);
        $this->assertEquals(1, $engine->vars['Once']);
    }

    public function test_else_inverted_conditions_and_picking(): void
    {
        $engine = $this->engine([
            E::variable('Hasil', 0),
            E::block([E::compareY('Kotak', E::LESS, '50')], [E::set('Hasil', 1)]),
            E::block([E::condition('else', 'System')], [E::set('Hasil', 2)]),
        ]);
        $engine->tick();
        $this->assertEquals(2, $engine->vars['Hasil']);

        $picked = $this->engine([
            E::block([E::compareY('Kotak', E::GREATER, '150')], [E::destroy('Kotak')]),
        ], [['x' => 10, 'y' => 100], ['x' => 50, 'y' => 200], ['x' => 90, 'y' => 300]]);
        $picked->tick();
        $this->assertEquals(1, $picked->count('Kotak'));
    }

    public function test_layout_change_happens_at_the_end_of_the_tick_and_globals_survive(): void
    {
        $engine = $this->engine([
            E::variable('Skor', 0),
            E::block([E::onStart()], [E::add('Skor', 5)]),
            E::block([E::keyDown(E::KEY_SPACE)], [E::goToLayout('L2')]),
        ]);

        $engine->press(E::KEY_SPACE);
        $engine->tick();

        $this->assertSame('L2', $engine->layoutName);
        $this->assertEquals(10, $engine->vars['Skor']);
        $this->assertEquals(0, $engine->count('Kotak'));
    }

    public function test_unknown_events_are_reported_instead_of_guessed(): void
    {
        $engine = $this->engine([E::block([E::everyTick()], [E::action('some-new-action', 'Kotak')])]);
        $engine->tick();

        $this->assertArrayHasKey('aksi objek "some-new-action"', $engine->unsupported);
    }

    public function test_expressions(): void
    {
        $host = $this->engine([]);

        $this->assertEquals(7, Expression::evaluate('1 + 2 * 3', $host));
        $this->assertSame('Skor: 12', Expression::evaluate('"Skor: " & (3 * 4)', $host));
        $this->assertEquals(5, Expression::evaluate('max(2, 5)', $host));
        $this->assertEquals(960, Expression::evaluate('LayoutWidth', $host));
        $this->assertEquals(100, Expression::evaluate('Kotak.X', $host));
        $this->assertEquals(1, Expression::evaluate('1 > 0 ? 1 : 2', $host));
    }

    public function test_runaway_object_creation_is_capped(): void
    {
        $engine = $this->engine([E::block([E::everyTick()], array_fill(0, 40, E::action('create-object', 'System', ['object-to-create' => 'Kotak', 'layer' => '"Main"', 'x' => '1', 'y' => '1'])))]);

        $engine->seconds(30);

        $this->assertLessThanOrEqual(3000, $engine->count('Kotak'));
    }
}
