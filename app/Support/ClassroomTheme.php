<?php

namespace App\Support;

final class ClassroomTheme
{
    public const PRESETS = [
        'classic' => ['label' => 'Pixel clássico', 'base' => '#004C94', 'accent' => '#F7941D', 'pattern' => 'grid'],
        'orbit' => ['label' => 'Órbita roxa', 'base' => '#422275', 'accent' => '#CE9CFF', 'pattern' => 'stars'],
        'forest' => ['label' => 'Bosque', 'base' => '#115B46', 'accent' => '#86E4A2', 'pattern' => 'dots'],
        'sunset' => ['label' => 'Pôr do sol', 'base' => '#8B314C', 'accent' => '#FFAE70', 'pattern' => 'stripes'],
        'ocean' => ['label' => 'Mar profundo', 'base' => '#075773', 'accent' => '#79E1EB', 'pattern' => 'waves'],
        'dev' => ['label' => 'Computador dev', 'base' => '#1B2B34', 'accent' => '#4ADE80', 'pattern' => 'code'],
        'network' => ['label' => 'Redes', 'base' => '#1D3557', 'accent' => '#F4D35E', 'pattern' => 'network'],
        'library' => ['label' => 'Biblioteca', 'base' => '#5C3A21', 'accent' => '#F2C57C', 'pattern' => 'shelf'],
        'lab' => ['label' => 'Laboratório', 'base' => '#22577A', 'accent' => '#80ED99', 'pattern' => 'bubbles'],
        'math' => ['label' => 'Exatas', 'base' => '#2B2D42', 'accent' => '#EF8354', 'pattern' => 'math'],
        'business' => ['label' => 'Gestão e negócios', 'base' => '#264653', 'accent' => '#E9C46A', 'pattern' => 'chart'],
        'energy' => ['label' => 'Elétrica', 'base' => '#33312E', 'accent' => '#FFD23F', 'pattern' => 'zigzag'],
        'arts' => ['label' => 'Artes e design', 'base' => '#6A1B5A', 'accent' => '#FF9ECF', 'pattern' => 'splash'],
    ];

    /**
     * Palettes that classrooms without a saved theme take in turn. New presets stay out of it, so those classrooms keep their look.
     */
    public const ROTATION = ['classic', 'orbit', 'forest', 'sunset', 'ocean'];

    public const PATTERNS = [
        'grid' => ['label' => 'Grade pixel', 'sprite' => 'book'],
        'stars' => ['label' => 'Constelação', 'sprite' => 'star'],
        'dots' => ['label' => 'Pontilhado', 'sprite' => 'coin'],
        'stripes' => ['label' => 'Faixas diagonais', 'sprite' => 'trophy'],
        'waves' => ['label' => 'Ondas', 'sprite' => 'chest'],
        'plain' => ['label' => 'Liso', 'sprite' => 'scroll'],
        'code' => ['label' => 'Linhas de código', 'sprite' => 'computer'],
        'network' => ['label' => 'Rede conectada', 'sprite' => 'network'],
        'shelf' => ['label' => 'Estante de livros', 'sprite' => 'book'],
        'bubbles' => ['label' => 'Bolhas de laboratório', 'sprite' => 'flask'],
        'math' => ['label' => 'Sinais de conta', 'sprite' => 'math'],
        'chart' => ['label' => 'Gráfico de barras', 'sprite' => 'chart'],
        'zigzag' => ['label' => 'Zigue-zague', 'sprite' => 'bolt'],
        'splash' => ['label' => 'Respingos de tinta', 'sprite' => 'brush'],
    ];

    private const COLOR_PATTERN = '/\A#[0-9a-f]{6}\z/i';

    public const COLOR_RULE = 'regex:'.self::COLOR_PATTERN;

    /** @return array{palette: string, label: string, base: string, accent: string, pattern: string, sprite: string} */
    public static function resolve(?string $palette, ?string $pattern = null, ?string $base = null, ?string $accent = null): array
    {
        $preset = self::PRESETS[$palette] ?? self::PRESETS['classic'];
        $custom = $palette === 'custom';
        $pattern = isset(self::PATTERNS[$pattern]) ? $pattern : $preset['pattern'];

        return [
            'palette' => $custom || isset(self::PRESETS[$palette]) ? $palette : 'classic',
            'label' => $custom ? 'Personalizado' : $preset['label'],
            'base' => $custom && $base !== null && preg_match(self::COLOR_PATTERN, $base) ? $base : $preset['base'],
            'accent' => $custom && $accent !== null && preg_match(self::COLOR_PATTERN, $accent) ? $accent : $preset['accent'],
            'pattern' => $pattern,
            'sprite' => self::PATTERNS[$pattern]['sprite'],
        ];
    }
}
