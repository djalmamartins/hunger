<?php

declare(strict_types=1);

namespace Source\Support;

/** Ícones de linha do Hunger (24 x 24, traço na cor do texto). */
final class Icon
{
    private const PATHS = [
        'home' => '<path d="M3 10.500 12 3l9 7.500V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'bag' => '<path d="M5 8h14l1 13H4z"/><path d="M8.500 10V7a3.500 3.500 0 0 1 7 0v3"/>',
        'orders' => '<rect x="4" y="4" width="16" height="17" rx="2.500"/><path d="M8.500 2.500v3M15.500 2.500v3M8.500 13l2.500 2.500 4.500-5"/>',
        'menu-book' => '<path d="M6 3h12a1.500 1.500 0 0 1 1.500 1.500V21l-3-2-2.250 2L12 19l-2.250 2-2.250-2-3 2V4.500A1.500 1.500 0 0 1 6 3z"/><path d="M8.500 8h7M8.500 12h5"/>',
        'money' => '<path d="M12 2.500v19M16.500 6.500C15.500 5.300 14 4.800 12 4.800c-2.500 0-4.300 1.200-4.300 3.300 0 4.600 9 2.400 9 7.400 0 2.300-2 3.700-4.700 3.700-2.200 0-4-.7-5-2.200"/>',
        'coin' => '<circle cx="12" cy="12" r="9"/><path d="M12 6.500v11M14.700 9c-.6-.8-1.500-1.100-2.700-1.100-1.500 0-2.600.7-2.600 1.900 0 2.700 5.400 1.500 5.400 4.300 0 1.300-1.200 2.100-2.800 2.100-1.300 0-2.400-.4-3-1.300"/>',
        'users' => '<circle cx="9" cy="8" r="3.500"/><path d="M2.500 20c0-3.600 2.900-6 6.500-6s6.500 2.400 6.500 6M16 4.800a3.500 3.500 0 0 1 0 6.400M18 14.500c2.200.8 3.500 2.700 3.500 5.500"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.500 21c0-4 3.300-6.500 7.500-6.500s7.500 2.500 7.500 6.500"/>',
        'star' => '<path d="m12 3 2.700 5.700 6.300.8-4.600 4.300 1.200 6.200L12 17l-5.600 3 1.200-6.200L3 9.500l6.300-.8z"/>',
        'megaphone' => '<path d="M4 10v4h3l9 5V5l-9 5zM19 9.500c1 .6 1.500 1.500 1.500 2.500s-.5 1.900-1.500 2.500M7.500 14.500 9 20h2.500l-1-4"/>',
        'ticket' => '<path d="M3 6h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4z"/><path d="M14 6v2.500M14 11v2M14 15.500V18"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.500l3.500 2"/>',
        'pin' => '<path d="M12 21.500S5 15 5 9.700a7 7 0 0 1 14 0C19 15 12 21.500 12 21.500z"/><circle cx="12" cy="9.700" r="2.600"/>',
        'area' => '<path d="M12 15s-4.500-4-4.500-7.200a4.500 4.500 0 0 1 9 0C16.500 11 12 15 12 15z"/><circle cx="12" cy="7.700" r="1.500"/><path d="M6 14.500 3 21h18l-3-6.500"/>',
        'chart' => '<path d="M4 21V9h4v12M10 21V4h4v17M16 21v-9h4v9M2.500 21h19"/>',
        'bars' => '<path d="M4 20v-4M9.300 20v-7M14.600 20V9M20 20V4"/>',
        'team' => '<circle cx="12" cy="9" r="3"/><path d="M6.500 19.500c0-3.300 2.400-5 5.500-5s5.500 1.700 5.500 5zM5.500 11A2.500 2.500 0 1 1 7 6.500M2 17c0-2 1.200-3.300 3-3.800M18.500 11A2.500 2.500 0 1 0 17 6.500M22 17c0-2-1.200-3.300-3-3.800"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="m10.200 3-.5 2.500-2 1.100-2.400-.8-1.800 3 1.900 1.700v2.900l-1.900 1.700 1.800 3 2.400-.8 2 1.200.5 2.500h3.600l.5-2.500 2-1.200 2.400.8 1.800-3-1.900-1.700v-2.900l1.900-1.700-1.800-3-2.400.8-2-1.100L13.800 3z"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.500 9.500a2.500 2.500 0 1 1 3.700 2.200c-.8.500-1.200 1-1.200 2M12 17v.01"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20.500 20.500-4.500-4.500"/>',
        'bell' => '<path d="M6 10a6 6 0 0 1 12 0c0 5 2 6.500 2 6.500H4S6 15 6 10zM10 20a2.200 2.200 0 0 0 4 0"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
        'right' => '<path d="m9 6 6 6-6 6"/>',
        'left' => '<path d="m15 6-6 6 6 6"/>',
        'arrow' => '<path d="M4 12h16M14 6l6 6-6 6"/>',
        'up' => '<path d="M12 20V4M6 10l6-6 6 6"/>',
        'down' => '<path d="M12 4v16M6 14l6 6 6-6"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-14.500-4L3 9.500M3 4.500v5h5M4 13a8 8 0 0 0 14.500 4l2.500-2.500M21 19.500v-5h-5"/>',
        'calendar' => '<rect x="3.500" y="5" width="17" height="16" rx="2"/><path d="M3.500 10h17M8 2.500V7M16 2.500V7"/>',
        'store' => '<path d="M4 10v11h16V10M3 9l2-6h14l2 6c0 1.600-1.300 2.600-3 2.600S15 10.600 15 9c0 1.600-1.300 2.600-3 2.600S9 10.600 9 9c0 1.600-1.300 2.600-3 2.600S3 10.600 3 9zM9.500 21v-6h5v6"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'minus' => '<path d="M5 12h14"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'check' => '<path d="m5 12.500 4.500 4.500L19 7"/>',
        'menu' => '<path d="M4 6.5h16M4 12h16M4 17.5h16"/>',
        'filter' => '<path d="M4 7h16M7 12h10M10 17h4"/>',
        'print' => '<path d="M7 8V3h10v5M7 17H4V8h16v9h-3M7 14h10v7H7z"/>',
        'phone' => '<path d="M5 3h4l1.500 5L8 10c1 2.500 3.500 5 6 6l2-2.500 5 1.500v4c0 1-1 2-2 2C10.500 21 3 13.500 3 5c0-1 1-2 2-2z"/>',
        'chat' => '<path d="M4 4h16v12h-8l-4.500 4v-4H4z"/>',
        'card' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 9.500h18M7 15h3"/>',
        'moto' => '<circle cx="6" cy="17" r="3"/><circle cx="18.500" cy="17" r="3"/><path d="M9 17h5.500c0-4 1.500-6 4-6.500L16.500 5H14M3 12h7l2 5M4 9h6v3H4z"/>',
        'map' => '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15M15 6v15"/>',
        'heart' => '<path d="M12 20.500S3.500 15.500 3.500 9.300A4.700 4.700 0 0 1 12 6.500a4.700 4.700 0 0 1 8.500 2.800c0 6.200-8.500 11.200-8.500 11.200z"/>',
        'smile' => '<circle cx="12" cy="12" r="9"/><path d="M8 14c.8 1.500 2.300 2.300 4 2.300s3.200-.8 4-2.300M9 9.500v.01M15 9.500v.01"/>',
        'target' => '<circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/><path d="M12 2.500V6M12 18v3.500M2.500 12H6M18 12h3.500"/>',
        'cutlery' => '<path d="M7 3v18M4.500 3v5a2.500 2.500 0 0 0 5 0V3M17 21v-7h-2.500V7c0-2.500 1-4 2.500-4z"/>',
        'logout' => '<path d="M10 4H5v16h5M15 8l4 4-4 4M19 12H9"/>',
        'more' => '<path d="M12 5.500v.01M12 12v.01M12 18.500v.01" stroke-width="3"/>',
        'wallet' => '<path d="M4 6h14v3M4 6v13h16V9H4M16 14h.01"/>',
        'trash' => '<path d="M4 6.500h16M9 6V3.500h6V6M6 6.500 7 21h10l1-14.500"/>',
        'edit' => '<path d="m4 20 1-4L16.500 4.500l3 3L8 19z"/>',
        'pause' => '<path d="M8.500 5v14M15.500 5v14"/>',
        'play' => '<path d="M6 3.500v17l14-8.500z"/>',
        'phone-app' => '<rect x="6.500" y="2.500" width="11" height="19" rx="2.500"/><path d="M10.500 18.500h3"/>',
        'instagram' => '<rect x="3.500" y="3.500" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17 7v.01"/>',
        'facebook' => '<circle cx="12" cy="12" r="9"/><path d="M12.500 21v-9.500c0-2 1-3 3-3M9.500 13h5.500"/>',
        'tiktok' => '<path d="M14 3v11.500a4 4 0 1 1-4-4M14 3c.3 3 2 4.700 5 5"/>',
        'youtube' => '<rect x="2.500" y="5.500" width="19" height="13" rx="4"/><path d="m10.500 9.500 4 2.500-4 2.500z"/>',
        'linkedin' => '<rect x="3.500" y="3.500" width="17" height="17" rx="3"/><path d="M8 10.500V17M8 7.500v.01M12 17v-6.500M12 13.500c0-4 4.500-4 4.500 0V17"/>',
    ];

    public static function svg(string $name, int $size = 20, string $class = '', bool $fill = false): string
    {
        return '<svg class="ic ' . $class . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="' . ($fill ? 'currentColor' : 'none')
            . '" stroke="currentColor" stroke-width="1.800" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . (self::PATHS[$name] ?? self::PATHS['help']) . '</svg>';
    }

    /** Logo dentro da página, em SVG. Com 121 px as hastes caem em pixels inteiros e ficam nítidas em qualquer tela. */
    public static function logo(int $width = 121): string
    {
        return str_replace('<svg ', '<svg width="' . $width . '" height="' . (int)round($width * 673 / 2127) . '" ', (string)file_get_contents(CONF_ROOT . '/public/assets/brand/hunger-logo.svg'));
    }

    public static function stars(int|float $rating): string
    {
        $out = '';
        for ($i = 1; $i <= 5; $i++) {
            $out .= self::svg('star', 14, $i <= round($rating) ? 'on' : 'off', true);
        }
        return '<span class="stars" role="img" aria-label="' . str_replace('.', ',', (string)$rating) . ' de 5 estrelas">' . $out . '</span>';
    }
}
