<?php

namespace App\Support;

final class PixelArt
{
    private const PALETTE = [
        'o' => '#071A33',
        'a' => '#004C94',
        'b' => '#2E7BC4',
        'y' => '#F7941D',
        'l' => '#FBC483',
        'd' => '#C96A00',
        'w' => '#FFFFFF',
        'p' => '#FBC483',
        's' => '#FFE3C2',
        'g' => '#FFC93C',
    ];

    private const SPRITES = [
        'eye' => [
            '....wwww....',
            '..ww....ww..',
            '.w...ww...w.',
            'w...wwww...w',
            '.w...ww...w.',
            '..ww....ww..',
            '....wwww....',
        ],
        'clipboard' => [
            '...wwww...',
            '.www..www.',
            '.wwwwwwww.',
            '.w......w.',
            '.w.wwww.w.',
            '.w......w.',
            '.w.wwww.w.',
            '.w......w.',
            '.w.wwww.w.',
            '.wwwwwwww.',
        ],
        'home' => [
            '.....ww.....',
            '....wwww....',
            '...wwwwww...',
            '..wwwwwwww..',
            '.wwwwwwwwww.',
            'wwwwwwwwwwww',
            '..wwwwwwww..',
            '..www..www..',
            '..www..www..',
            '..www..www..',
            '..www..www..',
            '..www..www..',
        ],
        'book' => [
            '............',
            '.wwww..wwww.',
            'w....ww....w',
            'w.ww.ww.ww.w',
            'w....ww....w',
            'w.ww.ww.ww.w',
            'w....ww....w',
            'w.ww.ww.ww.w',
            'w....ww....w',
            '.wwwwwwwwww.',
            '.....ww.....',
            '............',
        ],
        'lens' => [
            '...wwwww....',
            '..ww...ww...',
            '.ww.....ww..',
            '.w.......w..',
            '.w.......w..',
            '.w.......w..',
            '.ww.....ww..',
            '..ww...ww...',
            '...wwwwww...',
            '.......www..',
            '........www.',
            '.........www',
        ],
        'users' => [
            '...www......',
            '..wwwww.ww..',
            '..wwwww.www.',
            '..wwwww.www.',
            '...www..ww..',
            '............',
            '.wwwwwww.ww.',
            'wwwwwwwww.ww',
            'wwwwwwwww.ww',
            'wwwwwwwww.ww',
            'wwwwwwwww.ww',
            '............',
        ],
        'user-check' => [
            '..www........',
            '.wwwww.......',
            '.wwwww.......',
            '.wwwww.......',
            '..www........',
            '.............',
            'wwwwwww.....w',
            'wwwwwww....ww',
            'wwwwwww.w.ww.',
            'wwwwwww.www..',
            'wwwwwww..w...',
            '.............',
        ],
        'scroll' => [
            '.wwwwwwwwww.',
            'w..........w',
            'w.wwwwwwww.w',
            'w..........w',
            'w.wwwwwwww.w',
            'w..........w',
            'w.wwwww....w',
            'w..........w',
            'w.wwwwwwww.w',
            'w..........w',
            'w..........w',
            '.wwwwwwwwww.',
        ],
        'bell' => [
            '.....ww.....',
            '....wwww....',
            '...wwwwww...',
            '..wwwwwwww..',
            '..wwwwwwww..',
            '..wwwwwwww..',
            '..wwwwwwww..',
            '.wwwwwwwwww.',
            'wwwwwwwwwwww',
            'wwwwwwwwwwww',
            '............',
            '.....ww.....',
        ],
        'check' => [
            '..........ww',
            '.........www',
            '........www.',
            '.......www..',
            'ww....www...',
            'www..www....',
            '.wwwwww.....',
            '..wwww......',
            '...ww.......',
        ],
        'speaker' => [
            '....w......',
            '...ww...w..',
            'wwwww.w..w.',
            'wwwww..w.w.',
            'wwwww..w.w.',
            'wwwww..w.w.',
            'wwwww.w..w.',
            '...ww...w..',
            '....w......',
        ],
        'gear' => [
            '......wwww......',
            '......wwww......',
            '...ww.wwww.ww...',
            '..wwwwwwwwwwww..',
            '..wwwwwwwwwwww..',
            '...wwwwwwwwww...',
            'wwwwww....wwwwww',
            'wwwwww....wwwwww',
            'wwwwww....wwwwww',
            'wwwwww....wwwwww',
            '...wwwwwwwwww...',
            '..wwwwwwwwwwww..',
            '..wwwwwwwwwwww..',
            '...ww.wwww.ww...',
            '......wwww......',
            '......wwww......',
        ],
        'speaker-off' => [
            '....w......',
            '...ww......',
            'wwwww.w...w',
            'wwwww..w.w.',
            'wwwww...w..',
            'wwwww..w.w.',
            'wwwww.w...w',
            '...ww......',
            '....w......',
        ],
        'coin' => [
            '.....ooooo.....',
            '...oolllyyoo...',
            '..ollggyggyyo..',
            '.olgggylygggyo.',
            '.olggggyggggdo.',
            'olgaaaawaaaagdo',
            'olaawaawaaayado',
            'oyawwwawaaaaado',
            'oyaawaawayaaado',
            'oyawwwwawwwwado',
            '.oyaaaawaaaado.',
            '.oygggggggggdo.',
            '..oyygggggddo..',
            '...ooyydddoo...',
            '.....ooooo.....',
        ],
        'star' => [
            '......o......',
            '.....oyo.....',
            '.....oyo.....',
            '....oyyyo....',
            'ooooyyyyyoooo',
            'oyyyyyyyyyyyo',
            '.oyyyyyyyyyo.',
            '..oyyyyyyyo..',
            '..oyyyyyyyo..',
            '.oyyyoooyyyo.',
            '.oyyo...oyyo.',
            'oyoo.....ooyo',
            'oo.........oo',
        ],
        'trophy' => [
            '..oooooooo..',
            'oooyllyyyooo',
            'o.oyllyyyo.o',
            'o.oyllyyyo.o',
            'oooyllyyyooo',
            '..oyyyyyyo..',
            '...oyyyyo...',
            '....oyyo....',
            '.....oo.....',
            '....oyyo....',
            '...oyyyyo...',
            '..oooooooo..',
        ],
        'chest' => [
            '..oooooooo..',
            '.obbbbbbbbo.',
            'obaaaaaaaabo',
            'oaaaaaaaaaao',
            'oooooyyooooo',
            'oyyyyyllyyyo',
            'oaaaaayyaaao',
            'oaaaaaaaaaao',
            'oaaaaaaaaaao',
            'oooooooooooo',
        ],
        'cloud' => [
            '......wwww......',
            '...wwwwwwwwww...',
            '..wwwwwwwwwwww..',
            '.wwwwwwwwwwwwww.',
            'wwwwwwwwwwwwwwww',
            'ssssssssssssssss',
        ],
        'computer' => [
            'wwwwwwwwwwww',
            'w..........w',
            'w.w........w',
            'w..w.......w',
            'w.w..www...w',
            'w..........w',
            'w..........w',
            'wwwwwwwwwwww',
            '.....ww.....',
            '.....ww.....',
            '...wwwwww...',
        ],
        'network' => [
            '....www....',
            '....www....',
            '....www....',
            '...w...w...',
            '..w.....w..',
            '.w.......w.',
            'www.....www',
            'wwwwwwwwwww',
            'www.....www',
        ],
        'flask' => [
            '...wwwwww...',
            '....w..w....',
            '....w..w....',
            '...w....w...',
            '..w......w..',
            '.w...w....w.',
            'w..w....w..w',
            'wwwwwwwwwwww',
            'wwwwwwwwwwww',
        ],
        'math' => [
            '..w.........',
            '..w.........',
            'wwwww..wwwww',
            '..w.........',
            '..w.........',
            '............',
            '............',
            'w...w.......',
            '.w.w...wwwww',
            '..w.........',
            '.w.w...wwwww',
            'w...w.......',
        ],
        'chart' => [
            '.........ww.',
            '.........ww.',
            '.....ww..ww.',
            '.....ww..ww.',
            '.....ww..ww.',
            '.ww..ww..ww.',
            '.ww..ww..ww.',
            '.ww..ww..ww.',
            '.ww..ww..ww.',
            'wwwwwwwwwwww',
        ],
        'bolt' => [
            '.....wwwww..',
            '....wwwww...',
            '...wwwww....',
            '..wwwww.....',
            '.wwwwwwwww..',
            '.....wwww...',
            '....wwww....',
            '...wwww.....',
            '..www.......',
            '.ww.........',
            'w...........',
        ],
        'bulb' => [
            '....yyyy....',
            '..yyggggyy..',
            '.yggwwgggggy',
            '.ygwwggggggy',
            '.ygwgggggggy',
            '.yggggggggy.',
            '..yggggggy..',
            '...yggggy...',
            '...oooooo...',
            '....wwww....',
            '...oooooo...',
            '.....oo.....',
        ],
        'words' => [
            '.wwwwwwwwww.',
            'ww........ww',
            'w.wwww.ww..w',
            'w..........w',
            'w.ww.wwwww.w',
            'w..........w',
            'w.wwwww.ww.w',
            'ww........ww',
            '.wwwwwwwwww.',
            '..ww........',
            '.ww.........',
        ],
        'cards' => [
            '...wwwwwwwww',
            '...w.......w',
            'wwwwwwwww..w',
            'w.......w..w',
            'w.www...w..w',
            'w.......w..w',
            'w.wwwww.w..w',
            'w.......wwww',
            'w.ww....w...',
            'w.......w...',
            'wwwwwwwww...',
        ],
        'question' => [
            '...wwwwww...',
            '..wwwwwwww..',
            '.www....www.',
            '.ww......ww.',
            '........www.',
            '.......www..',
            '......www...',
            '.....www....',
            '.....ww.....',
            '............',
            '.....ww.....',
            '.....ww.....',
        ],
        'trail' => [
            '........wwww',
            '........wwww',
            '........www.',
            '........w...',
            '........w...',
            '......wwwwww',
            '......wwwwww',
            '...wwwwwwwww',
            '...wwwwwwwww',
            'wwwwwwwwwwww',
            'wwwwwwwwwwww',
        ],
        'link' => [
            '.......www..',
            '......w...w.',
            '.....w.....w',
            '....w..w...w',
            '...w..w...w.',
            '..w..w...w..',
            '.w...w..w...',
            'w...w..w....',
            'w.....w.....',
            '.w...w......',
            '..www.......',
        ],
        'brush' => [
            '..........ww',
            '.........www',
            '........www.',
            '.......www..',
            '......www...',
            '.....www....',
            '...wwww.....',
            '..wwwww.....',
            '.wwwww......',
            'wwwww.......',
            'www.........',
            'w...........',
        ],
    ];

    /**
     * @param  array<string, string>  $palette
     */
    public static function rects(string $name, array $palette = []): string
    {
        $colors = array_merge(self::PALETTE, $palette);
        $output = '';

        foreach (self::SPRITES[$name] as $y => $row) {
            $x = 0;
            $width = strlen($row);

            while ($x < $width) {
                $char = $row[$x];
                $run = 1;

                while ($x + $run < $width && $row[$x + $run] === $char) {
                    $run++;
                }

                if ($char !== '.') {
                    $output .= sprintf('<rect x="%d" y="%d" width="%d" height="1" fill="%s"/>', $x, $y, $run, $colors[$char]);
                }

                $x += $run;
            }
        }

        return $output;
    }

    public static function has(string $name): bool
    {
        return isset(self::SPRITES[$name]);
    }

    /**
     * One-colour sprites are drawn in white for dark backgrounds such as the menu.
     */
    public static function isMonochrome(string $name): bool
    {
        return trim(implode('', self::SPRITES[$name]), '.w') === '';
    }

    /**
     * @param  array<string, string>  $palette
     */
    public static function svg(string $name, string $class = '', array $palette = []): string
    {
        $rows = self::SPRITES[$name];

        return sprintf(
            '<svg class="%s" viewBox="0 0 %d %d" shape-rendering="crispEdges" aria-hidden="true" focusable="false">%s</svg>',
            e($class),
            strlen($rows[0]),
            count($rows),
            self::rects($name, $palette),
        );
    }
}
