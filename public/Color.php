<?php

/**
 * Color helpers for slideshow background values (#rgb, #rrggbb or common CSS color names).
 */
class Color {
    private const NAMES = [
        'black' => '000000', 'white' => 'ffffff', 'gray' => '808080', 'grey' => '808080',
        'silver' => 'c0c0c0', 'darkgray' => 'a9a9a9', 'darkgrey' => 'a9a9a9',
        'dimgray' => '696969', 'dimgrey' => '696969', 'lightgray' => 'd3d3d3',
        'lightgrey' => 'd3d3d3', 'gainsboro' => 'dcdcdc', 'whitesmoke' => 'f5f5f5',
        'red' => 'ff0000', 'maroon' => '800000', 'green' => '008000', 'lime' => '00ff00',
        'olive' => '808000', 'yellow' => 'ffff00', 'navy' => '000080', 'blue' => '0000ff',
        'teal' => '008080', 'aqua' => '00ffff', 'cyan' => '00ffff', 'purple' => '800080',
        'fuchsia' => 'ff00ff', 'magenta' => 'ff00ff', 'orange' => 'ffa500',
        'brown' => 'a52a2a', 'pink' => 'ffc0cb', 'beige' => 'f5f5dc', 'ivory' => 'fffff0',
        'midnightblue' => '191970', 'darkslategray' => '2f4f4f', 'darkslategrey' => '2f4f4f',
    ];

    /**
     * Converts a CSS color (#rgb, #rrggbb or a common color name) to RGB.
     * Without this, names like "black" were parsed as hex and became green.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    public static function parse(string $color): array {
        $value = strtolower(trim($color));
        if (isset(self::NAMES[$value])) {
            $hex = self::NAMES[$value];
        } elseif (preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/', $value, $m)) {
            $hex = strlen($m[1]) === 3
                ? $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2]
                : $m[1];
        } else {
            error_log("Unknown background color '$color', using black");
            $hex = '000000';
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
