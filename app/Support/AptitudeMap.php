<?php

namespace App\Support;

use App\Enums\AptitudeLevel;
use Illuminate\Support\Collection;

/**
 * Geometry of the aptitude map: one axis per aptitude, one ring per level and one outline for each moment.
 *
 * Coordinates are in the space of the drawing, WIDTH by HEIGHT, with the first axis pointing up.
 */
final class AptitudeMap
{
    /**
     * With fewer axes the outline is a line or a dot, and there is no shape to read.
     */
    public const MIN_AXES = 3;

    public const WIDTH = 340;

    public const HEIGHT = 310;

    private const RADIUS = 112;

    /**
     * Distance from the end of an axis to the centre of its number, and from there to the name.
     */
    private const NUMBER_GAP = 24;

    private const NAME_GAP = 18;

    /**
     * Characters in each line of a name. The name takes two lines at most: the list beside the map has it in full.
     */
    private const NAME_LINE = 18;

    private const LINE_HEIGHT = 15;

    /**
     * The map of the aptitudes already seen, or null while there are too few of them.
     *
     * @param  Collection<int, array{number: int, name: string, first: ?AptitudeLevel, latest: ?AptitudeLevel}>  $aptitudes
     * @return array{
     *     rings: list<array{level: AptitudeLevel, points: string, x: float, y: float}>,
     *     axes: list<array{number: int, name: list<array{text: string, y: float}>, x: float, y: float, numberX: float, numberY: float, nameX: float, anchor: string}>,
     *     first: list<array{x: float, y: float}>,
     *     latest: list<array{x: float, y: float}>,
     *     moved: bool
     * }|null
     */
    public static function draw(Collection $aptitudes): ?array
    {
        $seen = $aptitudes->whereNotNull('latest')->values();

        if ($seen->count() < self::MIN_AXES) {
            return null;
        }

        $angles = $seen->map(fn (array $row, int $index): float => 2 * M_PI * $index / $seen->count() - M_PI / 2);
        $outline = fn (string $moment): array => $seen
            ->map(fn (array $row, int $index): array => self::point($angles[$index], self::RADIUS * $row[$moment]->value / count(AptitudeLevel::cases())))
            ->all();

        return [
            'rings' => array_map(function (AptitudeLevel $level) use ($angles): array {
                $distance = self::RADIUS * $level->value / count(AptitudeLevel::cases());
                $top = self::point($angles[0], $distance);

                return [
                    'level' => $level,
                    'points' => self::path($angles->map(fn (float $angle): array => self::point($angle, $distance))->all()),
                    ...$top,
                ];
            }, AptitudeLevel::cases()),
            'axes' => $seen->map(fn (array $row, int $index): array => self::axis($row, $angles[$index]))->all(),
            'first' => $outline('first'),
            'latest' => $outline('latest'),
            'moved' => $seen->contains(fn (array $row): bool => $row['first'] !== $row['latest']),
        ];
    }

    /**
     * The "points" attribute of an SVG polygon.
     *
     * @param  list<array{x: float, y: float}>  $points
     */
    public static function path(array $points): string
    {
        return implode(' ', array_map(fn (array $point): string => "{$point['x']},{$point['y']}", $points));
    }

    /**
     * An axis with its number at the tip and the name after the number: beside it on the sides, above it on top and
     * below it at the bottom.
     *
     * @param  array{number: int, name: string}  $row
     * @return array{number: int, name: list<array{text: string, y: float}>, x: float, y: float, numberX: float, numberY: float, nameX: float, anchor: string}
     */
    private static function axis(array $row, float $angle): array
    {
        $end = self::point($angle, self::RADIUS);
        $number = self::point($angle, self::RADIUS + self::NUMBER_GAP);
        $side = abs(cos($angle)) < 0.2 ? 0 : cos($angle) <=> 0;
        $lines = self::lines($row['name']);
        $height = (count($lines) - 1) * self::LINE_HEIGHT;

        $firstLine = match (true) {
            $side !== 0 => $number['y'] + 4 - $height / 2,
            sin($angle) < 0 => $number['y'] - self::NAME_GAP - $height,
            default => $number['y'] + self::NAME_GAP + 10,
        };

        return [
            'number' => $row['number'],
            'name' => array_map(fn (string $text, int $line): array => [
                'text' => $text,
                'y' => round($firstLine + $line * self::LINE_HEIGHT, 1),
            ], $lines, array_keys($lines)),
            'x' => $end['x'],
            'y' => $end['y'],
            'numberX' => $number['x'],
            'numberY' => $number['y'],
            'nameX' => $number['x'] + $side * self::NAME_GAP,
            'anchor' => ['end', 'middle', 'start'][$side + 1],
        ];
    }

    /**
     * @return array{x: float, y: float}
     */
    private static function point(float $angle, float $distance): array
    {
        return [
            'x' => round(self::WIDTH / 2 + $distance * cos($angle), 1),
            'y' => round(self::HEIGHT / 2 + $distance * sin($angle), 1),
        ];
    }

    /**
     * Break a name at the spaces. Whatever does not fit in the second line ends with an ellipsis.
     *
     * @return list<string>
     */
    private static function lines(string $name): array
    {
        $lines = [''];

        foreach (explode(' ', $name) as $word) {
            $current = count($lines) - 1;
            $longer = trim("{$lines[$current]} {$word}");

            if ($lines[$current] === '' || mb_strlen($longer) <= self::NAME_LINE || $current === 1) {
                $lines[$current] = $longer;
            } else {
                $lines[] = $word;
            }
        }

        return array_map(fn (string $line): string => str($line)->limit(self::NAME_LINE, '…')->toString(), $lines);
    }
}
