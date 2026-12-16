<?php

namespace Tests\Unit\Support;

use App\Enums\AptitudeLevel;
use App\Support\AptitudeMap;
use PHPUnit\Framework\TestCase;

class AptitudeMapTest extends TestCase
{
    public function test_each_level_is_one_step_further_from_the_centre_and_the_first_axis_points_up(): void
    {
        $map = AptitudeMap::draw(collect([
            $this->row(1, AptitudeLevel::NotYet, AptitudeLevel::Beyond),
            $this->row(2, AptitudeLevel::NotYet, AptitudeLevel::OnTheirOwn),
            $this->row(3, AptitudeLevel::WithHelp, AptitudeLevel::WithHelp),
            $this->row(4, AptitudeLevel::WithHelp, AptitudeLevel::NotYet),
        ]));

        $this->assertSame([
            ['x' => 170.0, 'y' => 43.0],
            ['x' => 254.0, 'y' => 155.0],
            ['x' => 170.0, 'y' => 211.0],
            ['x' => 142.0, 'y' => 155.0],
        ], $map['latest']);
        $this->assertSame([
            ['x' => 170.0, 'y' => 127.0],
            ['x' => 198.0, 'y' => 155.0],
            ['x' => 170.0, 'y' => 211.0],
            ['x' => 114.0, 'y' => 155.0],
        ], $map['first']);
        $this->assertTrue($map['moved']);
        $this->assertSame('170,43 282,155 170,267 58,155', $map['rings'][3]['points']);
    }

    public function test_aptitude_never_assessed_has_no_axis_and_the_others_keep_their_numbers(): void
    {
        $map = AptitudeMap::draw(collect([
            $this->row(1, AptitudeLevel::WithHelp, AptitudeLevel::WithHelp),
            $this->row(2),
            $this->row(3, AptitudeLevel::WithHelp, AptitudeLevel::WithHelp),
            $this->row(4, AptitudeLevel::NotYet, AptitudeLevel::NotYet),
        ]));

        $this->assertSame([1, 3, 4], array_column($map['axes'], 'number'));
        $this->assertFalse($map['moved']);
    }

    public function test_there_is_no_map_with_fewer_than_three_assessed_aptitudes(): void
    {
        $this->assertNull(AptitudeMap::draw(collect([
            $this->row(1, AptitudeLevel::WithHelp, AptitudeLevel::Beyond),
            $this->row(2, AptitudeLevel::WithHelp, AptitudeLevel::Beyond),
            $this->row(3),
        ])));
    }

    public function test_long_name_breaks_in_two_lines_and_ends_with_an_ellipsis(): void
    {
        $map = AptitudeMap::draw(collect([
            $this->row(1, AptitudeLevel::WithHelp, AptitudeLevel::WithHelp, 'Estilo com CSS'),
            $this->row(2, AptitudeLevel::WithHelp, AptitudeLevel::WithHelp, 'Colaboração e comunicação'),
            $this->row(3, AptitudeLevel::WithHelp, AptitudeLevel::WithHelp, 'Monta uma página a partir de um desenho feito no papel'),
        ]));

        $this->assertSame(['Estilo com CSS'], array_column($map['axes'][0]['name'], 'text'));
        $this->assertSame(['Colaboração e', 'comunicação'], array_column($map['axes'][1]['name'], 'text'));
        $this->assertSame(['Monta uma página a', 'partir de um desen…'], array_column($map['axes'][2]['name'], 'text'));
    }

    /**
     * @return array{number: int, name: string, first: ?AptitudeLevel, latest: ?AptitudeLevel}
     */
    private function row(int $number, ?AptitudeLevel $first = null, ?AptitudeLevel $latest = null, ?string $name = null): array
    {
        return ['number' => $number, 'name' => $name ?? "Aptidão {$number}", 'first' => $first, 'latest' => $latest];
    }
}
