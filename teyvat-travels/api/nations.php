<?php
declare(strict_types=1);

/* Returns the shared nation presentation map used by the catalog, booking panel, and admin package pages. */
function nationPresentationMap(): array
{
    return [
        'Mondstadt' => [
            'code_prefix' => 'MOND',
            'image' => 'assets/img/mondstadt.webp',
            'image_alt' => 'Green highlands and clear blue skies of Mondstadt',
            'accent' => '#82d7bd',
            'nation_link' => 'html/nation-html/mondstadt.html',
        ],
        'Liyue' => [
            'code_prefix' => 'LIYU',
            'image' => 'assets/img/liyue.jpeg',
            'image_alt' => 'Warm sunset over the rocky peaks and valleys of Liyue',
            'accent' => '#e7bd69',
            'nation_link' => 'html/nation-html/liyue.html',
        ],
        'Inazuma' => [
            'code_prefix' => 'INAZ',
            'image' => 'assets/img/inazuma.webp',
            'image_alt' => 'Inazuma island architecture framed by cherry blossoms',
            'accent' => '#c59bed',
            'nation_link' => 'html/nation-html/inazuma.html',
        ],
        'Sumeru' => [
            'code_prefix' => 'SUME',
            'image' => 'assets/img/sumeru.webp',
            'image_alt' => 'A great tree above Sumeru hills and waterfalls',
            'accent' => '#a6d46c',
            'nation_link' => 'html/nation-html/sumeru.html',
        ],
        'Fontaine' => [
            'code_prefix' => 'FONT',
            'image' => 'assets/img/fontaine.webp',
            'image_alt' => 'Luminous towers and blue waters of Fontaine',
            'accent' => '#7ed9e7',
            'nation_link' => 'html/nation-html/fontaine.html',
        ],
        'Natlan' => [
            'code_prefix' => 'NATL',
            'image' => 'assets/img/natlan.webp',
            'image_alt' => 'Sunlit volcanic plains and distant mesas of Natlan',
            'accent' => '#ff936d',
            'nation_link' => 'html/nation-html/natlan.html',
        ],
        'Snezhnaya' => [
            'code_prefix' => 'SNEZ',
            'image' => 'assets/img/snezhnaya.webp',
            'image_alt' => 'Frozen Snezhnaya skyline beneath a deep blue sky',
            'accent' => '#a6ddf3',
            'nation_link' => 'html/nation-html/snezhnaya.html',
        ],
    ];
}

if (strcasecmp(realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: '', __FILE__) === 0) {
    require_once __DIR__ . '/helpers.php';
    jsonResponse(true, nationPresentationMap());
}
