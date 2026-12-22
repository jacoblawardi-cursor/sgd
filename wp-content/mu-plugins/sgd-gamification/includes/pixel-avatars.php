<?php
/**
 * 16-Bit SNES Chrono Trigger–Style Pixel Art Engine
 *
 * Provides:
 * - Full-body animated 16-bit hero sprites (32x38 pixel art, 2-frame stepped idle + pixel aura & dais)
 *   for the 5 Armory RPG classes: paladin, warrior, mage, hunter, shaman.
 * - 16x16 SNES RPG menu bust portraits for all 10 Hero Avatar Wardrobe options.
 * - Run-length encoded crisp SVG output (shape-rendering="crispEdges") for razor-sharp pixels at any scale.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Helper: Convert an array of equal-length character rows + palette map into RLE SVG <rect> markup.
 */
function sgd_pixel_rows_to_rects( array $rows, array $palette, $offset_x = 0, $offset_y = 0 ) {
    $out = '';
    foreach ( $rows as $y => $row ) {
        $len = strlen( $row );
        $x = 0;
        while ( $x < $len ) {
            $ch = $row[ $x ];
            if ( $ch === '.' || $ch === ' ' || ! isset( $palette[ $ch ] ) ) {
                $x++;
                continue;
            }
            $run = 1;
            while ( ( $x + $run ) < $len && $row[ $x + $run ] === $ch ) {
                $run++;
            }
            $px = $x + $offset_x;
            $py = $y + $offset_y;
            $fill = $palette[ $ch ];
            $out .= '<rect x="' . $px . '" y="' . $py . '" width="' . $run . '" height="1" fill="' . $fill . '"/>';
            $x += $run;
        }
    }
    return $out;
}

/**
 * Map stored avatar keys (emoji or slug) to canonical 16-bit portrait keys.
 */
function sgd_resolve_pixel_portrait_key( $avatar_key ) {
    $raw = trim( (string) $avatar_key );
    $map = [
        '⚔️'   => 'paladin',
        '⚔'    => 'paladin',
        '🏹'   => 'ranger',
        '⚡'   => 'shaman',
        '🧙‍♀️' => 'archmage',
        '🧙‍♂️' => 'archmage',
        '🧙'   => 'archmage',
        '🛡️'   => 'guardian',
        '🛡'   => 'guardian',
        '🗡️'   => 'rogue',
        '🗡'   => 'rogue',
        '👑'   => 'marshal',
        '💼'   => 'tactician',
        '🐉'   => 'dragon',
        '🔥'   => 'crono',
        // Direct class slugs
        'paladin'   => 'paladin',
        'warrior'   => 'crono',
        'mage'      => 'archmage',
        'hunter'    => 'ranger',
        'shaman'    => 'shaman',
        'ranger'    => 'ranger',
        'archmage'  => 'archmage',
        'guardian'  => 'guardian',
        'rogue'     => 'rogue',
        'marshal'   => 'marshal',
        'tactician' => 'tactician',
        'dragon'    => 'dragon',
        'crono'     => 'crono',
    ];
    return $map[ $raw ] ?? 'crono';
}

/**
 * Get the 16x16 Chrono Trigger–style SNES status portrait definitions.
 * Every row is strictly 16 characters wide (16x16 grid).
 */
function sgd_get_pixel_portrait_defs() {
    static $defs = null;
    if ( $defs !== null ) {
        return $defs;
    }

    $base = [
        'k' => '#181224', // Deep SNES indigo-black outline
        'w' => '#fffef8', // Crisp white eye specular
        's' => '#ffe0bd', // Warm skin highlight
        'S' => '#f0b686', // Warm skin midtone
        'd' => '#c27a52', // Warm skin shadow
        'p' => '#e88b88', // Subtle cheek / lip
    ];

    $defs = [
        // 1. CRONO / FLAMEKEEPER (Classic Toriyama spiky red hair + white headband + blue/red scarf)
        'crono' => [
            'bg1' => '#1d2b53',
            'bg2' => '#3b2048',
            'border' => '#f5ac3a',
            'palette' => array_merge( $base, [
                'r' => '#ff6b35',
                'R' => '#d9381e',
                'q' => '#8c1d18',
                'b' => '#f8fafc',
                'B' => '#cbd5e1',
                'e' => '#2563eb',
                'E' => '#1d4ed8',
                'c' => '#ef4444',
                'C' => '#991b1b',
                't' => '#3b82f6',
                'T' => '#1e40af',
                'g' => '#ffd166',
            ] ),
            'rows' => [
                '...k..k...k.....',
                '..krkkrk.krk.k..',
                '.krrRRrrkrrRrk..',
                '.krRRRRRRRRRRk..',
                '.kRRbbbbbbbbRk..',
                '..kqBBBBBBBBqk..',
                '..kqssssssssSk..',
                '..ksswksswkSSk..',
                '..kssekssEkSSk..',
                '...kSssssSdSk...',
                '...kSSpddSSk....',
                '..kccCCggCCck...',
                '.kttccccccccTtk.',
                '.kttTCcggcCTttk.',
                '.ktttTccccTtttk.',
                '.kTTTkkkkkkTTTk.',
            ],
        ],

        // 2. SUN PALADIN (Spiky golden-blonde hair + crimson headband + royal blue/gold plate)
        'paladin' => [
            'bg1' => '#12264f',
            'bg2' => '#2b4478',
            'border' => '#ffd700',
            'palette' => $base + [
                'h' => '#fff08a',
                'H' => '#e8b931',
                'q' => '#9c6b16',
                'r' => '#ef4444',
                'R' => '#991b1b',
                'e' => '#1d6ce0',
                'g' => '#ffe066',
                'G' => '#c98a18',
                'a' => '#2563eb',
                'A' => '#153478',
            ],
            'rows' => [
                '...k..k..k..k...',
                '..khkhhkkhhkhk..',
                '.khhHHhhHHhhHk..',
                '.khHHHHHHHHHHk..',
                '.kHqrrrrrrrrqk..',
                '..kqRRRRRRRRqk..',
                '..kqssssssssSk..',
                '..ksswksswkSSk..',
                '..kssekssEkSSk..',
                '...kSssssSdSk...',
                '...kSSpddSSk....',
                '.kggkAAggAAkggk.',
                'kggGkaAAAAakGggk',
                'kGGkgaAggAagkGGk',
                'kAAkgAAAAAAgkAAk',
                '.kAAkGGGGGGkAAk.',
            ],
        ],

        // 3. WINDRUNNER RANGER (Emerald ranger hood + golden hair + forest scarf)
        'ranger' => [
            'bg1' => '#0e2f24',
            'bg2' => '#1e523a',
            'border' => '#6ee7b7',
            'palette' => $base + [
                'm' => '#34d399',
                'M' => '#10895c',
                'n' => '#0a4d36',
                'h' => '#fde68a',
                'H' => '#d9a441',
                'e' => '#059669',
                'g' => '#fbbf24',
                'l' => '#b45309',
                'L' => '#78350f',
            ],
            'rows' => [
                '....kkkkkkkk....',
                '..kkmmMMMMmmkk..',
                '.kmmMMMMMMMMnmk.',
                '.kmMhhhHHhhhnnk.',
                '.kMnhHssssHhnnk.',
                '.kMnhssssssHnnk.',
                '.kMnhswksswkHnk.',
                '.kMnhsekssEkHnk.',
                '.kMnhSssssSdHnk.',
                '..knhkSppdSkhnk.',
                '..kMMnkkkkknMMk.',
                '.kMMmmggggmmMMk.',
                '.kMllMMMMMMllMk.',
                '.kMLLlMMMMlLLMk.',
                '.kMnnlgggglnnMk.',
                '.kMnnkkkkkknnMk.',
            ],
        ],

        // 4. STORM SHAMAN (Wild teal-black hair + bone horns + glowing cyan storm eyes + wolf fur)
        'shaman' => [
            'bg1' => '#0c223d',
            'bg2' => '#16456e',
            'border' => '#38bdf8',
            'palette' => $base + [
                'h' => '#67e8f9',
                'H' => '#1e3a5f',
                'q' => '#0f1f38',
                'b' => '#f5ebe0',
                'B' => '#bfa893',
                'e' => '#00f5ff',
                'g' => '#f59e0b',
                'f' => '#e2e8f0',
                'F' => '#94a3b8',
                't' => '#14b8a6',
                'T' => '#0f766e',
            ],
            'rows' => [
                '.k..k..kk..k..k.',
                'kbkHHkhHHhkHHkbk',
                '.kBHHhHHHHhHHBk.',
                '.kHHggggggggHHk.',
                '.kHqssssssssHqk.',
                '.kHqsSssssSSqqk.',
                '..ksseksskeSSk..',
                '..ksswessweSSk..',
                '...kSssssSdSk...',
                '...kHSSddSSHk...',
                '.kffkggggggkffk.',
                'kffFktTTTTtkFffk',
                'kFFfktTggTtkfFFk',
                'ktttktTTTTtktttk',
                'kTTTktTggTtkTTTk',
                '.kTTkkkkkkkkTTk.',
            ],
        ],

        // 5. ARCANE ARCHMAGE (Magus / Jaina silver-violet sweeping hair + high purple collar)
        'archmage' => [
            'bg1' => '#1a1033',
            'bg2' => '#3c1e66',
            'border' => '#c084fc',
            'palette' => $base + [
                'h' => '#f3e8ff',
                'H' => '#c084fc',
                'q' => '#6b21a8',
                'v' => '#7c3aed',
                'V' => '#4c1d95',
                'g' => '#fde047',
                'c' => '#38bdf8',
                'e' => '#7c3aed',
            ],
            'rows' => [
                '...kkkkkkkkkk...',
                '..khhHHHHHHhhk..',
                '.khhHHgckgHHqqk.',
                '.khHggccccggHqk.',
                '.khHqssssssSHqk.',
                '.khHqssssssSHqk.',
                '.khHqswksswkSqk.',
                '.khHqsekssEkSqk.',
                '.kHHqSssssSdSHk.',
                '.kVkqSSppdSSqkVk',
                '.kVvkqkkkkkkqVvk',
                '.kVVvgVVVVgvVVVk',
                '.kVVvggccggvVVVk',
                '.kVVVgVVVVgVVVVk',
                '.kVVVgVVVVgVVVVk',
                '..kVVkkkkkkVVk..',
            ],
        ],

        // 6. IRONFORGE GUARDIAN (Winged steel-gold dwarf helm + bright fiery braided beard)
        'guardian' => [
            'bg1' => '#2b1810',
            'bg2' => '#572e16',
            'border' => '#f59e0b',
            'palette' => $base + [
                'm' => '#e2e8f0',
                'M' => '#94a3b8',
                'n' => '#475569',
                'g' => '#ffd166',
                'G' => '#b45309',
                'r' => '#fb923c',
                'R' => '#ea580c',
                'q' => '#9a3412',
                'e' => '#0284c7',
            ],
            'rows' => [
                '.k..kkkkkkkk..k.',
                'kmkkmmMMMMmmkkmk',
                'kMkmggGGGGggmkMk',
                '.kmMMMMMMMMMMmk.',
                '..knggggggggnk..',
                '..knkssssssknk..',
                '..knswksswkSnk..',
                '..krsekssEkSrk..',
                '.krrRssssssRrrk.',
                '.krRRRRRRRRRRrk.',
                '.krrRRrrrrRRrrk.',
                '.kMqrRRggRRrqMk.',
                '.kMMqrRRRRrqMMk.',
                '.kMMnqrRRrqnMMk.',
                '.kMnnkqrRrqknnMk',
                '..knnnkqqkknnnk.',
            ],
        ],

        // 7. SHADOW BLADE (Midnight swept hair + glowing emerald blindfold/visor + purple cowl)
        'rogue' => [
            'bg1' => '#140c24',
            'bg2' => '#2d1447',
            'border' => '#a855f7',
            'palette' => $base + [
                'h' => '#475569',
                'H' => '#1e293b',
                'v' => '#a855f7',
                'V' => '#581c87',
                'e' => '#4ade80',
                'E' => '#16a34a',
                'a' => '#334155',
                'A' => '#0f172a',
            ],
            'rows' => [
                '...k..kkkk..k...',
                '..khkhhhhhhkhk..',
                '.khhHHHHHHHHhhk.',
                '.khHHHHHHHHHHhk.',
                '..kHssssssssHk..',
                '..kHvvvvvvvvHk..',
                '..kHveEkkEevHk..',
                '..kHveEkkEevHk..',
                '..kHVVvvvvVVHk..',
                '...kSssssSdSk...',
                '..kVVVVVVVVVVk..',
                '.kvVVvvvvvvVVvk.',
                'kAAvVVvvvvVVvAAk',
                'kaAvVVVVVVVVvAak',
                'kAAaVVVVVVVVaAAk',
                '.kAAkkkkkkkkAAk.',
            ],
        ],

        // 8. GRAND MARSHAL (Golden royal crown + auburn hair + royal crimson velvet & ermine mantle)
        'marshal' => [
            'bg1' => '#2c122e',
            'bg2' => '#591e42',
            'border' => '#ffd700',
            'palette' => array_merge( $base, [
                'g' => '#fff07c',
                'G' => '#d99b1e',
                'r' => '#ef4444',
                'h' => '#92400e',
                'H' => '#5c260a',
                'e' => '#1d4ed8',
                'E' => '#1e3a8a',
                'p' => '#be123c',
                'P' => '#7f1d1d',
                'f' => '#f8fafc',
                'F' => '#cbd5e1',
                'u' => '#e88b88',
            ] ),
            'rows' => [
                '..k..k.kk.k..k..',
                '..kgkggkggkgk...',
                '..kggggrggggk...',
                '..kGGGGGGGGGk...',
                '.khhHHHHHHHHhhk.',
                '.khHssssssssHhk.',
                '.khHswksswkSHhk.',
                '.khHsekssEkSHhk.',
                '..kHSssssSdSHk..',
                '..kHSSuuddSSHk..',
                '.kffkggggggkffk.',
                'kppFfpGGGGpfFppk',
                'kppPfpPPPPpfPppk',
                'kPPPfgPPPPgfPPPk',
                'kPPPFgPPPPgFPPPk',
                '.kPPkkkkkkkkPPk.',
            ],
        ],

        // 9. GUILD TACTICIAN (Lucca-inspired Chrono Trigger brass goggles + indigo hair + scholar uniform)
        'tactician' => [
            'bg1' => '#112240',
            'bg2' => '#1d3b66',
            'border' => '#60a5fa',
            'palette' => $base + [
                'h' => '#818cf8',
                'H' => '#4338ca',
                'q' => '#27207a',
                'g' => '#fbbf24',
                'c' => '#e0f2fe',
                'C' => '#38bdf8',
                'e' => '#1e3a8a',
                't' => '#f1f5f9',
                'b' => '#2563eb',
                'B' => '#172554',
                'r' => '#ef4444',
            ],
            'rows' => [
                '...kkkkkkkkkk...',
                '..khhHHHHHHhhk..',
                '.khhgggggggghhk.',
                '.khgcCgggCcgHhk.',
                '.khhggggggggHhk.',
                '.khHssssssssHhk.',
                '.khHswksswkSHhk.',
                '.khHsekssEkSHhk.',
                '..kHSssssSdSHk..',
                '..kHSSppddSSHk..',
                '.kbbkttRRttkbbk.',
                'kbbBkttrrtkBbbk.',
                'kbbBkbgrrgbBbbk.',
                'kBBBkbbrrbbBBBk.',
                'kBBBkbbBBbbBBBk.',
                '.kBBkkkkkkkkBBk.',
            ],
        ],

        // 10. DRAGON ASPECT (Crimson-gold dragon horned helm + glowing amber dragon eyes)
        'dragon' => [
            'bg1' => '#2b0d14',
            'bg2' => '#63151d',
            'border' => '#fb923c',
            'palette' => $base + [
                'r' => '#f87171',
                'R' => '#dc2626',
                'q' => '#7f1d1d',
                'g' => '#fde047',
                'G' => '#ca8a04',
                'e' => '#fef08a',
                'E' => '#f97316',
                'n' => '#181224',
            ],
            'rows' => [
                '.k..k..kk..k..k.',
                'kgkkrrRRRRrrkkgk',
                'kGgrrRRRRRRrrgGk',
                '.kGrRggggggRrGk.',
                '..kRrGGGGGGrrk..',
                '..kRnnnnnnnnRk..',
                '..kRneEnneEnRk..',
                '..kRnEEnnEEnRk..',
                '..kRnnnnnnnnRk..',
                '..kRqggGGggqRk..',
                '.kggkRRRRRRkggk.',
                'krrGkRRggRRkGrrk',
                'krRRkRRggRRkRRrk',
                'kRRqkRRRRRRkqRRk',
                'kRRqkRRggRRkqRRk',
                '.kqqkkkkkkkkqqk.',
            ],
        ],
    ];

    // Add crisp uppercase iris highlight 'E' and crimson tie 'R' where referenced
    $defs['crono']['palette']['E']      = '#1d4ed8';
    $defs['paladin']['palette']['E']    = '#1e40af';
    $defs['ranger']['palette']['E']     = '#047857';
    $defs['archmage']['palette']['E']   = '#5b21b6';
    $defs['guardian']['palette']['E']   = '#0369a1';
    $defs['marshal']['palette']['E']    = '#1e3a8a';
    $defs['tactician']['palette']['E']  = '#1e3a8a';
    $defs['tactician']['palette']['R']  = '#dc2626';
    // Fix row 3 of marshal ('S' -> 'G' in crown rim)
    $defs['marshal']['rows'][3]         = '..kGGGGGGGGGk...';

    return $defs;
}

/**
 * Render a crisp 16-bit Chrono Trigger–style SNES character bust portrait SVG.
 */
function sgd_render_pixel_portrait( $avatar_key, $size = 40, $extra_class = '' ) {
    // Allow any 16-bit Quest Icon key to be used directly as a character avatar too!
    $clean_key = sanitize_key( (string) $avatar_key );
    if ( $clean_key !== '' && function_exists( 'sgd_get_pixel_quest_icon_defs' ) ) {
        $q_defs = sgd_get_pixel_quest_icon_defs();
        if ( isset( $q_defs[ $clean_key ] ) ) {
            return sgd_render_pixel_quest_icon( $clean_key, $size, trim( 'sgd-pixel-portrait-svg ' . $extra_class ) );
        }
    }

    $key = sgd_resolve_pixel_portrait_key( $avatar_key );
    $defs = sgd_get_pixel_portrait_defs();
    $def = $defs[ $key ] ?? $defs['crono'];

    $size = max( 16, (int) $size );
    $cls = trim( 'sgd-pixel-portrait-svg sgd-pixel-portrait-' . esc_attr( $key ) . ' ' . esc_attr( $extra_class ) );
    $rects = sgd_pixel_rows_to_rects( $def['rows'], $def['palette'], 1, 1 );

    $bg1 = $def['bg1'];
    $bg2 = $def['bg2'];
    $bdr = $def['border'];

    $svg  = '<svg class="' . $cls . '" viewBox="0 0 18 18" width="' . $size . '" height="' . $size . '" shape-rendering="crispEdges" aria-hidden="true" focusable="false">';
    // 16-bit two-tone SNES portrait window background
    $svg .= '<rect x="1" y="1" width="16" height="16" fill="' . $bg1 . '"/>';
    $svg .= '<rect x="1" y="9" width="16" height="8" fill="' . $bg2 . '"/>';
    // Subtle SNES dithered horizon band
    $svg .= '<rect x="2" y="8" width="2" height="1" fill="' . $bg2 . '"/>';
    $svg .= '<rect x="6" y="8" width="2" height="1" fill="' . $bg2 . '"/>';
    $svg .= '<rect x="10" y="8" width="2" height="1" fill="' . $bg2 . '"/>';
    $svg .= '<rect x="14" y="8" width="2" height="1" fill="' . $bg2 . '"/>';
    // Subtle corner highlight pixels
    $svg .= '<rect x="2" y="2" width="1" height="1" fill="#ffffff" fill-opacity="0.22"/>';
    $svg .= '<rect x="15" y="2" width="1" height="1" fill="#ffffff" fill-opacity="0.16"/>';
    // Character bust pixels
    $svg .= $rects;
    // Crisp 1px SNES frame border with corner dark pixels
    $svg .= '<rect x="1" y="0" width="16" height="1" fill="' . $bdr . '"/>';
    $svg .= '<rect x="1" y="17" width="16" height="1" fill="' . $bdr . '"/>';
    $svg .= '<rect x="0" y="1" width="1" height="16" fill="' . $bdr . '"/>';
    $svg .= '<rect x="17" y="1" width="1" height="16" fill="' . $bdr . '"/>';
    $svg .= '<rect x="0" y="0" width="1" height="1" fill="#181224"/>';
    $svg .= '<rect x="17" y="0" width="1" height="1" fill="#181224"/>';
    $svg .= '<rect x="0" y="17" width="1" height="1" fill="#181224"/>';
    $svg .= '<rect x="17" y="17" width="1" height="1" fill="#181224"/>';
    $svg .= '</svg>';

    return $svg;
}

/**
 * Full-body 32x38 16-bit Chrono Trigger–style battle sprites (2-frame idle animation)
 * for all 5 Armory RPG Classes: paladin, warrior, mage, hunter, shaman.
 * Every row is strictly 32 characters wide; weapons and shields are gripped directly by hands.
 */
function sgd_get_pixel_sprite_defs() {
    static $sprites = null;
    if ( $sprites !== null ) {
        return $sprites;
    }

    $skin = [
        'k' => '#181224', // Deep SNES dark indigo outline
        'w' => '#fffef8', // Pure crisp specular white
        's' => '#ffe0bd', // Skin highlight
        'S' => '#f0b686', // Skin midtone
        'd' => '#c27a52', // Skin shadow
        'p' => '#e88b88', // Warm blush / mouth tint
    ];

    $sprites = [
        // ============================================================
        // 1. PALADIN — Holy Sun Crusader (Golden spiky hair, blue-gold plate, flaming Ashbringer gripped firmly + Royal Shield)
        // ============================================================
        'paladin' => [
            'aura_primary'   => '#ffd700',
            'aura_secondary' => '#38bdf8',
            'rune_color'     => '#ffbe3b',
            'palette' => $skin + [
                'h' => '#fff08a',
                'H' => '#e8b931',
                'q' => '#9c6b16',
                'r' => '#ef4444',
                'R' => '#991b1b',
                'e' => '#2563eb',
                'E' => '#1e40af',
                'g' => '#ffe066',
                'G' => '#cc8e1c',
                'o' => '#7a4b0b',
                'a' => '#3b82f6',
                'A' => '#1d4ed8',
                'b' => '#12265c',
                'm' => '#e2e8f0',
                'M' => '#94a3b8',
                'n' => '#475569',
                'f' => '#fff59d',
                'F' => '#ff9800',
                'x' => '#e63900',
                'c' => '#38bdf8',
            ],
            'frame1' => [
                '.......k........................',
                '......kfk.......k..k..k.........',
                '.....kfFfk....k.hk.hk.hk........',
                '.....kFxfk...khhkhkhkhkhhk......',
                '.....kfFfk..khhHHhHHHhhHHk......',
                '.....kFffk..khHHHHHHHHHHHhk.....',
                '.....kfFfk..kHqrrrrrrrrRqqk.....',
                '.....kFxfk...kqkRRRRRRrkqk......',
                '.....kfFfk...kqssssssssSqk......',
                '.....kFffk...ksswksswkSSqk......',
                '.....kfFfk...kssekssEkSSqk......',
                '.....kFxfk....kSssssssSdSk......',
                '.....kfgfk....kSSsppddSSk.......',
                '.....kfwfk.....kkSSSSSkk........',
                '.....kfgfk...kggkrrrrrkggk......',
                '....kgggggk.kgGGkaAAAakGGgk.....',
                '....kgoGogkkgGggkagcgakggGgk....',
                '.....kGkgGkkGGokgaAAAagkoGGk....',
                '.....kGkskmMkokaAgGAgakoMmkggg..',
                '.....kGkSkmMkkkaaAAAaaakMmkgAgk.',
                '......kssskmk.kggGcGggk.kskgAgk.',
                '......kSsskk..kGoGGGoGk.kskgcgk.',
                '.......kkk...kbbkAAgAAkbbkkgAgk.',
                '............kbbkAAAggAAkbbkgAgk.',
                '...........kbbkAAAgAAAgAkbbgggk.',
                '...........kbbkmmkmmkmmkbbk.kk..',
                '...........kbbkmMkMMkMmkbbk.....',
                '...........kbbkggk..kggkbbk.....',
                '...........kbbkGGk..kGGkbbk.....',
                '...........kbbkmmk..kmmkbbk.....',
                '...........kggkmMk..kMmkggk.....',
                '............kkmMmk..kmMmkk......',
                '...........kgggGkk..kkGgggk.....',
                '..........kgGGGokk..kkoGGGgk....',
                '..........kGooookk..kkooooGk....',
                '..........kkkkkkk....kkkkkkk....',
                '................................',
                '................................',
            ],
            'frame2' => [
                '................................',
                '.......k........................',
                '......kfk.......k..k..k.........',
                '.....kFffk....k.hk.hk.hk........',
                '.....kfFfk...khhkhkhkhkhhk......',
                '.....kFxfk..khhHHhHHHhhHHk......',
                '.....kfFfk..khHHHHHHHHHHHhk.....',
                '.....kFffk..kHqrrrrrrrrRqqk.....',
                '.....kfFfk...kqkRRRRRRrkqk......',
                '.....kFxfk...kqssssssssSqk......',
                '.....kfFfk...ksswksswkSSqk......',
                '.....kFffk...kssekssEkSSqk......',
                '.....kfgfk....kSssssssSdSk......',
                '.....kfwfk....kSSsppddSSk.......',
                '.....kfgfk.....kkSSSSSkk........',
                '....kgggggk..kggkrrrrrkggk......',
                '....kgoGogk.kgGGkaAAAakGGgk.....',
                '.....kGkgGkkGGggkagcgakggGgk....',
                '.....kGkskmMkokaAgGAgakoMmkggg..',
                '.....kGkSkmMkkkaaAAAaaakMmkgAgk.',
                '......kssskmk.kggGcGggk.kskgAgk.',
                '......kSsskk..kGoGGGoGk.kskgcgk.',
                '.......kkk..kbbkAAAgAAkbbkkgAgk.',
                '...........kbbkAAAAggAAkbbkgAgk.',
                '..........kbbkAAAAgAAAgAkbbgggk.',
                '..........kbb.kmmkmmkmmkbbk.kk..',
                '..........kbb.kmMkMMkMmkbbk.....',
                '..........kbb.kggk..kggkbbk.....',
                '..........kbb.kGGk..kGGkbbk.....',
                '..........kbb.kmmk..kmmkbbk.....',
                '..........kgg.kmMk..kMmkggk.....',
                '............kkmMmk..kmMmkk......',
                '...........kgggGkk..kkGgggk.....',
                '..........kgGGGokk..kkoGGGgk....',
                '..........kGooookk..kkooooGk....',
                '..........kkkkkkk....kkkkkkk....',
                '................................',
                '................................',
            ],
        ],

        // ============================================================
        // 2. WARRIOR — Crimson Spiky-Haired Blademaster (Direct Chrono Trigger Crono tribute!)
        // ============================================================
        'warrior' => [
            'aura_primary'   => '#ff6b35',
            'aura_secondary' => '#ffd166',
            'rune_color'     => '#f97316',
            'palette' => array_merge( $skin, [
                'r' => '#ff6b35',
                'R' => '#d9381e',
                'q' => '#8c1d18',
                'b' => '#f8fafc',
                'B' => '#cbd5e1',
                'e' => '#2563eb',
                'E' => '#1e40af',
                'c' => '#ef4444',
                'C' => '#991b1b',
                't' => '#38bdf8',
                'T' => '#1d4ed8',
                'u' => '#1e3a8a',
                'l' => '#d97706',
                'L' => '#92400e',
                'o' => '#5c2808',
                'g' => '#ffd166',
                'G' => '#b45309',
                'm' => '#f1f5f9',
                'M' => '#94a3b8',
                'n' => '#475569',
                'z' => '#fef3c7',
                'Z' => '#d6c49e',
            ] ),
            'frame1' => [
                '................................',
                '.............k...k..............',
                '..........k.krk.krk.k...........',
                '....k....krkrrkrkrrkrk.k........',
                '...kwk..krrRRrRRrRRrRrk.........',
                '..kwMk.krrRRRRRRRRRRRRrk........',
                '..kmMk.krRRRRRRRRRRRRRqk........',
                '...kmMk.kqbbbbbbbbbbBqkbkk......',
                '...kmMk..kqBBBBBBBBBqqkbBBk.....',
                '....kmMk.kqssssssssSSk..kBk.....',
                '....kmMk.ksswksswkSSSk..........',
                '.....kmMkkssekssEkSSSk..........',
                '.....kmMk.kSssssssSdSk..........',
                '......kmMkkSSsppddSSk...........',
                '......kmMk.kkSSSSSkk............',
                '.......kmMkcCCgggCCckk..........',
                '.......kmMccccccccCCCckk........',
                '........kggktTTllTTtccCCck......',
                '.......kggGktTlgglTTk.kCCck.....',
                '.......ksskktTTllTTtssk.kck.....',
                '.......kSskktTTuuTTtSsk.........',
                '........kk..klllggllkk..........',
                '............kLLLooLLLk..........',
                '...........kzzZZkkZZzzk.........',
                '..........kzzzZZkkZZzzzk........',
                '..........kzzZZk..kZZzzk........',
                '..........kzZZZk..kZZZzk........',
                '..........kllLLk..kLLllk........',
                '..........klLLok..koLLlk........',
                '..........kllLLk..kLLllk........',
                '..........klLLok..koLLlk........',
                '.........kllLLok..koLLllk.......',
                '........kllLLook..kooLLllk......',
                '........kLLooook..kooooLLk......',
                '........kLooookk..kkooooLk......',
                '........kkkkkkk....kkkkkkk......',
                '................................',
                '................................',
            ],
            'frame2' => [
                '................................',
                '................................',
                '.............k...k..............',
                '..........k.krk.krk.k...........',
                '....k....krkrrkrkrrkrk.k........',
                '...kmk..krrRRrRRrRRrRrk.........',
                '..kmMk.krrRRRRRRRRRRRRrk........',
                '..kmMk.krRRRRRRRRRRRRRqk........',
                '...kmMk.kqbbbbbbbbbbBqkbbkk.....',
                '...kmMk..kqBBBBBBBBBqqk.bBBk....',
                '....kmMk.kqssssssssSSk...kBk....',
                '....kmMk.ksswksswkSSSk..........',
                '.....kmMkkssekssEkSSSk..........',
                '.....kmMk.kSssssssSdSk..........',
                '......kmMkkSSsppddSSk...........',
                '......kmMk.kkSSSSSkk............',
                '.......kmMkcCCgggCCckk..........',
                '.......kmMccccccccCCCckkk.......',
                '........kggktTTllTTtkccCCck.....',
                '.......kggGktTlgglTTk..kCCk.....',
                '.......ksskktTTllTTtssk.kck.....',
                '.......kSskktTTuuTTtSsk.........',
                '........kk..klllggllkk..........',
                '............kLLLooLLLk..........',
                '...........kzzZZkkZZzzk.........',
                '..........kzzzZZkkZZzzzk........',
                '..........kzzZZk..kZZzzk........',
                '..........kzZZZk..kZZZzk........',
                '..........kllLLk..kLLllk........',
                '..........klLLok..koLLlk........',
                '..........kllLLk..kLLllk........',
                '.........kllLLok..koLLllk.......',
                '........kllLLook..kooLLllk......',
                '........kLLooook..kooooLLk......',
                '........kLooookk..kkooooLk......',
                '........kkkkkkk....kkkkkkk......',
                '................................',
                '................................',
            ],
        ],

        // ============================================================
        // 3. MAGE — Twilight Archmage (Magus-inspired silver-lavender hair, staff held directly + glowing arcane book)
        // ============================================================
        'mage' => [
            'aura_primary'   => '#38bdf8',
            'aura_secondary' => '#c084fc',
            'rune_color'     => '#a855f7',
            'palette' => $skin + [
                'h' => '#f3e8ff',
                'H' => '#c084fc',
                'q' => '#6b21a8',
                'v' => '#7c3aed',
                'V' => '#4c1d95',
                'u' => '#2e1065',
                'a' => '#3b82f6',
                'g' => '#fde047',
                'G' => '#ca8a04',
                'c' => '#67e8f9',
                'C' => '#0284c7',
                'e' => '#7c3aed',
                'E' => '#5b21b6',
                'l' => '#92400e',
                'L' => '#5c2808',
                'b' => '#fef9c3',
            ],
            'frame1' => [
                '......kk........................',
                '.....kcck.....kkkkkkkkkk........',
                '....kcwCck...khhHHHHHHhhk.......',
                '....kccCck..khhHHHHHHHHqqk......',
                '.....kggk..khhHHgckgHHqqqk......',
                '......kGk..khHggccccggHHqk......',
                '......klk..khHqssssssssHqk......',
                '......klk..khHqsswksswkSqk......',
                '......kLk..khHqssEkssEkSqk......',
                '......klk..khHqqSssssSdSHk......',
                '......klk..kHHqqSSppdSSqHk......',
                '......kLk.kvVkqqkkSSSSkqqkVk....',
                '......klk.kvVVkggkggggkggkVVk...',
                '......klk.kVVvkgVVgccVVgkvVVk...',
                '......kLk.kVVkggVVccccVVggkVk...',
                '......klkksskkvVVVgVVgVVVvkskk..',
                '......kssSskkkvVVVgVVgVVVvkSssk.',
                '......kSsskk.kvVVVgVVgVVVVkbbGbk',
                '......klk....kvVVggggggVVVkbGbbk',
                '......kLk....kvVVGVVccVGVVkccck.',
                '......klk...kvVVVVVVVVVVVVVk....',
                '......klk...kvVVVuVVggVVuVVk....',
                '......kLk..kvVVVuuVVggVVuuVVk...',
                '......klk..kvVVVuuVVVVVVuuVVk...',
                '......klk..kVVVVuuVVggVVuuVVk...',
                '......kLk..kVVVuuuVVggVVuuuVk...',
                '......klk..kVVVuuuVVVVVVuuuVk...',
                '......klk..kVVuuuuVVggVVuuuuVk..',
                '......kLk..kgggggggggggggggggk..',
                '......klk..kGGGGGGGGGGGGGGGGGk..',
                '......klk...kkkuuuuk..kuuukkk...',
                '......kLk.....kVVVVk..kVVVVk....',
                '......kkk....kVVuuuk..kuuuVVk...',
                '.............kkkkkkk..kkkkkkk...',
                '................................',
                '................................',
                '................................',
                '................................',
            ],
            'frame2' => [
                '................................',
                '......kk......kkkkkkkkkk........',
                '.....kcck....khhHHHHHHhhk.......',
                '....kcwCck..khhHHHHHHHHqqk......',
                '....kccCck.khhHHgckgHHqqqk......',
                '.....kggk..khHggccccggHHqk......',
                '......kGk..khHqssssssssHqk......',
                '......klk..khHqsswksswkSqk......',
                '......klk..khHqssEkssEkSqk......',
                '......kLk..khHqqSssssSdSHk......',
                '......klk..kHHqqSSppdSSqHk......',
                '......klk.kvVkqqkkSSSSkqqkVk....',
                '......kLk.kvVVkggkggggkggkVVk...',
                '......klk.kVVvkgVVgccVVgkvVVk...',
                '......klk.kVVkggVVccccVVggkVk...',
                '......kLkksskkvVVVgVVgVVVvkskk..',
                '......kssSskkkvVVVgVVgVVVvkSssk.',
                '......kSsskk.kvVVVgVVgVVVVk.kk..',
                '......klk....kvVVggggggVVVkbbGbk',
                '......klk....kvVVGVVccVGVVkbGbbk',
                '......kLk...kvVVVVVVVVVVVVVkcck.',
                '......klk...kvVVVuVVggVVuVVk....',
                '......klk..kvVVVuuVVggVVuuVVk...',
                '......kLk.kvVVVVuuVVVVVVuuVVk...',
                '......klk.kVVVVVuuVVggVVuuVVk...',
                '......klk.kVVVVuuuVVggVVuuuVk...',
                '......kLk.kVVVVuuuVVVVVVuuuVk...',
                '......klk.kVVVuuuuVVggVVuuuuVk..',
                '......klk..kgggggggggggggggggk..',
                '......kLk..kGGGGGGGGGGGGGGGGGk..',
                '......klk...kkkuuuuk..kuuukkk...',
                '......klk.....kVVVVk..kVVVVk....',
                '......kkk....kVVuuuk..kuuuVVk...',
                '.............kkkkkkk..kkkkkkk...',
                '................................',
                '................................',
                '................................',
                '................................',
            ],
        ],

        // ============================================================
        // 4. HUNTER — Windrunner Ranger (Emerald hood, golden hair, quiver on back, gripped curved bow & glowing arrow)
        // ============================================================
        'hunter' => [
            'aura_primary'   => '#4ade80',
            'aura_secondary' => '#67e8f9',
            'rune_color'     => '#22c55e',
            'palette' => $skin + [
                'h' => '#fef08a',
                'H' => '#eab308',
                'q' => '#a16207',
                'm' => '#34d399',
                'M' => '#10895c',
                'n' => '#064e3b',
                'l' => '#b45309',
                'L' => '#78350f',
                'o' => '#451a03',
                'g' => '#ffd166',
                'G' => '#b45309',
                'c' => '#67e8f9',
                'e' => '#059669',
                'E' => '#047857',
                'f' => '#fef3c7',
                'F' => '#d6c49e',
            ],
            'frame1' => [
                '...........kkkkkkkk.............',
                '.........kkmmMMMMmmkk...........',
                '........kmmMMMMMMMMnmk..........',
                '.......kmMMhhhHHhhhnnmk.kk......',
                '......kmMMhhHHHHHHhhnnkkffk.....',
                '......kMMnHssssssssSHnkkLLk.....',
                '......kMMnhsswksswkSHnkkLLk.kk..',
                '......kMMnhssekssEkSHnk.kLkkGgk.',
                '.......kMnHSssssssSdHnk..kkGgk..',
                '.......kMnHSSsppddSSHnk..kGgk...',
                '........knhkkSSSSSkkhnk..kGk....',
                '.......kffFFggggggFFffk..kGk....',
                '......kffMMmMMMMMMmMMffk.kGk....',
                '.....kFfkmmMllMMllMmmlkfkGk.....',
                '....kFfk.kmMllggllMMk.kkGk......',
                '....kkk..kMMllMMllMMkkssGkc.....',
                '........ksskMMllMMksskSskcck....',
                '........kSskllllllkSsk.kkcwck...',
                '.........kkkLLggLLkkk...kcck....',
                '..........kMMmMMmMMk....kGk.....',
                '.........kMMmMnnMmMMk...kGk.....',
                '.........kMMmMkkMmMMk...kGgk....',
                '.........kMMnk..knMMk....kGgk...',
                '..........kLLk..kLLk.....kGgk...',
                '..........kllk..kllk......kk....',
                '..........kLLk..kLLk............',
                '.........kllLk..kLllk...........',
                '.........kLLLk..kLLLk...........',
                '.........kllLk..kLllk...........',
                '........kllLLk..kLLllk..........',
                '........kLLook..kooLLk..........',
                '........kLoook..koooLk..........',
                '........kkkkkk..kkkkkk..........',
                '................................',
                '................................',
                '................................',
                '................................',
                '................................',
            ],
            'frame2' => [
                '................................',
                '...........kkkkkkkk.............',
                '.........kkmmMMMMmmkk...........',
                '........kmmMMMMMMMMnmk..........',
                '.......kmMMhhhHHhhhnnmk.kk......',
                '......kmMMhhHHHHHHhhnnkkffk.....',
                '......kMMnHssssssssSHnkkLLk.....',
                '......kMMnhsswksswkSHnkkLLk.kk..',
                '......kMMnhssekssEkSHnk.kLkkGgk.',
                '.......kMnHSssssssSdHnk..kkGgk..',
                '.......kMnHSSsppddSSHnk..kGgk...',
                '........knhkkSSSSSkkhnk..kGk....',
                '.......kffFFggggggFFffk..kGk....',
                '.....kfffMMmMMMMMMmMMffk.kGk....',
                '....kFffkmmMllMMllMmmlkfkGk.....',
                '...kFfk..kmMllggllMMk.kkGk......',
                '...kkk...kMMllMMllMMkkssGkc.....',
                '........ksskMMllMMksskSskcck....',
                '........kSskllllllkSsk.kkcwck...',
                '.........kkkLLggLLkkk...kcck....',
                '..........kMMmMMmMMk....kGk.....',
                '.........kMMmMnnMmMMk...kGk.....',
                '.........kMMmMkkMmMMk...kGgk....',
                '.........kMMnk..knMMk....kGgk...',
                '..........kLLk..kLLk.....kGgk...',
                '..........kllk..kllk......kk....',
                '.........kllLk..kLllk...........',
                '.........kLLLk..kLLLk...........',
                '.........kllLk..kLllk...........',
                '........kllLLk..kLLllk..........',
                '........kLLook..kooLLk..........',
                '........kLoook..koooLk..........',
                '........kkkkkk..kkkkkk..........',
                '................................',
                '................................',
                '................................',
                '................................',
                '................................',
            ],
        ],

        // ============================================================
        // 5. SHAMAN — Tempest Stormcaller (Wild teal-indigo hair, horned circlet, wolf fur, gripped lightning Doomhammer & runic buckler)
        // ============================================================
        'shaman' => [
            'aura_primary'   => '#38bdf8',
            'aura_secondary' => '#facc15',
            'rune_color'     => '#00e5ff',
            'palette' => $skin + [
                'h' => '#67e8f9',
                'H' => '#1e3a5f',
                'q' => '#0f1f38',
                'b' => '#f5ebe0',
                'B' => '#bfa893',
                'e' => '#00f5ff',
                'g' => '#f59e0b',
                'G' => '#b45309',
                'o' => '#6b3406',
                'f' => '#e2e8f0',
                'F' => '#94a3b8',
                'n' => '#475569',
                't' => '#14b8a6',
                'T' => '#0f766e',
                'u' => '#134e4a',
                'c' => '#38bdf8',
                'y' => '#fef08a',
            ],
            'frame1' => [
                '..........k..k..kk..k..k........',
                '.....y...kbkHHkhHHhkHHkbk.......',
                '....kcnk..kBHHhHHHHhHHBk........',
                '...kcnnnk.kHHHhHHHHhHHHk........',
                '...kngggnkHHggggggggggHHk.......',
                '...knGggnkHqssssssssssHqk.......',
                '...kcnnnk.kqsSssssssSSqqk.......',
                '....kcnk...ksseksskeSSqk........',
                '.....kGk...ksswessweSSqk........',
                '.....kGk....kSssssssSdSk........',
                '.....kGk....kHSSppddSSHk........',
                '.....kGk..kffkggggggkffk........',
                '.....kGk.kffFktTTTTtkFffk.......',
                '.....kGk.kFFfkTTggTTkfFFk..kkk..',
                '.....kGkkssFnkTTccTTknFsskkgGgk.',
                '.....kssSskkkktTTTTtkkkSskgGtGgk',
                '.....kSsskk...ktuuTtk..kskgGcGgk',
                '......kGk....kggGGggk..kskgGtGgk',
                '......kkk....kGoGGoGk...kkgGgggk',
                '............ktTTttTTtk....kgggk.',
                '...........ktTTtTTtTTtk....kkk..',
                '...........ktTTuuuuTTtk.........',
                '...........kTTuukkuuTTk.........',
                '...........kTuuk..kuuTk.........',
                '...........kgggk..kgggk.........',
                '...........kGogk..kgoGk.........',
                '...........kfffk..kfffk.........',
                '...........kFFnk..knFFk.........',
                '..........kffFFk..kFFffk........',
                '.........kffFFnk..knFFffk.......',
                '.........kFFnnnk..knnnFFk.......',
                '.........knnnnnk..knnnnnk.......',
                '.........kkkkkkk..kkkkkkk.......',
                '................................',
                '................................',
                '................................',
                '................................',
                '................................',
            ],
            'frame2' => [
                '................................',
                '....y.....k..k..kk..k..k........',
                '...kcnk..kbkHHkhHHhkHHkbk.......',
                '...kcnnnk.kBHHhHHHHhHHBk........',
                '...kngggnkKHHHhHHHHhHHHk........',
                '...knGggnkHHggggggggggHHk.......',
                '...kcyynk.kHqssssssssssHqk......',
                '....kcnk..kqsSssssssSSqqk.......',
                '.....kGk...ksseksskeSSqk........',
                '.....kGk...ksswessweSSqk........',
                '.....kGk....kSssssssSdSk........',
                '.....kGk....kHSSppddSSHk........',
                '.....kGk..kffkggggggkffk........',
                '.....kGk.kffFktTTTTtkFffk..kkk..',
                '.....kGk.kFFfkTTggTTkfFFk.kgGgk.',
                '.....kGkkssFnkTTccTTknFsskgGtGgk',
                '.....kssSskkkktTTTTtkkkSskgGcGgk',
                '.....kSsskk...ktuuTtk..kskgGtGgk',
                '......kGk....kggGGggk...kkgGgggk',
                '......kkk....kGoGGoGk.....kgggk.',
                '............ktTTttTTtk.....kkk..',
                '...........ktTTtTTtTTtk.........',
                '...........ktTTuuuuTTtk.........',
                '...........kTTuukkuuTTk.........',
                '...........kTuuk..kuuTk.........',
                '...........kgggk..kgggk.........',
                '...........kGogk..kgoGk.........',
                '...........kfffk..kfffk.........',
                '..........kffFFk..kFFffk........',
                '.........kffFFnk..knFFffk.......',
                '.........kFFnnnk..knnnFFk.......',
                '.........knnnnnk..knnnnnk.......',
                '.........kkkkkkk..kkkkkkk.......',
                '................................',
                '................................',
                '................................',
                '................................',
                '................................',
            ],
        ],
    ];

    // Align Mage, Hunter, Shaman feet cleanly onto row 35 so all 5 classes stand squarely on the stone pedestal
    $padTop = function( array $rows, $n ) {
        $empty = str_repeat( '.', 32 );
        for ( $i = 0; $i < $n; $i++ ) {
            array_unshift( $rows, $empty );
            array_pop( $rows );
        }
        return $rows;
    };
    $sprites['mage']['frame1']   = $padTop( $sprites['mage']['frame1'], 2 );
    $sprites['mage']['frame2']   = $padTop( $sprites['mage']['frame2'], 2 );
    $sprites['hunter']['frame1'] = $padTop( $sprites['hunter']['frame1'], 3 );
    $sprites['hunter']['frame2'] = $padTop( $sprites['hunter']['frame2'], 3 );
    $sprites['shaman']['frame1'] = $padTop( $sprites['shaman']['frame1'], 3 );
    $sprites['shaman']['frame2'] = $padTop( $sprites['shaman']['frame2'], 3 );

    // Fix accidental 'K' typo in shaman frame2 row 4 (now row 7 after padTop)
    $sprites['shaman']['frame2'][7] = '...kngggnk.kHHhHHHHhHHHk........';

    return $sprites;
}

/**
 * Render the full-body 16-bit Chrono Trigger–style animated hero sprite SVG
 * complete with pixel stone dais, stepped rune circle, and toggleable 16-bit aura particles.
 *
 * @param string $rpg_class  paladin | warrior | mage | hunter | shaman
 * @return string            Inline SVG HTML
 */
function sgd_render_pixel_hero_stage_svg( $rpg_class = 'paladin' ) {
    $sprites = sgd_get_pixel_sprite_defs();
    $key = isset( $sprites[ $rpg_class ] ) ? $rpg_class : 'paladin';
    $def = $sprites[ $key ];

    $aura1 = $def['aura_primary'];
    $aura2 = $def['aura_secondary'];
    $rune  = $def['rune_color'];

    $norm = function( array $rows ) {
        $out = [];
        foreach ( $rows as $r ) {
            $len = strlen( $r );
            if ( $len < 32 ) {
                $r .= str_repeat( '.', 32 - $len );
            } elseif ( $len > 32 ) {
                $r = substr( $r, 0, 32 );
            }
            $out[] = $r;
        }
        return $out;
    };

    $f1_rects = sgd_pixel_rows_to_rects( $norm( $def['frame1'] ), $def['palette'], 6, 4 );
    $f2_rects = sgd_pixel_rows_to_rects( $norm( $def['frame2'] ), $def['palette'], 6, 4 );

    // 44x50 pixel grid scaled cleanly with crispEdges
    $svg  = '<svg class="sgd-char-model-svg sgd-pixel-hero-svg sgd-pixel-class-' . esc_attr( $key ) . '" viewBox="0 0 44 50" width="100%" height="100%" shape-rendering="crispEdges" role="img" aria-label="16-bit ' . esc_attr( ucfirst( $key ) ) . ' Hero Sprite">';

    // 1. PIXEL STONE DAIS & STEPPED MAGIC RUNE RING (Rows 38..48)
    $svg .= '<g class="sgd-pixel-pedestal">';
    // Outer stone pedestal shadow
    $svg .= '<rect x="6" y="42" width="32" height="4" fill="#0d111a"/>';
    $svg .= '<rect x="9" y="46" width="26" height="2" fill="#07090f"/>';
    // Stepped stone top surface
    $svg .= '<rect x="7" y="40" width="30" height="3" fill="#1e293b"/>';
    $svg .= '<rect x="10" y="38" width="24" height="3" fill="#283548"/>';
    $svg .= '<rect x="13" y="37" width="18" height="2" fill="#334155"/>';
    // Stone bevel highlight & trim
    $svg .= '<rect x="10" y="38" width="24" height="1" fill="#475569"/>';
    $svg .= '<rect x="7" y="42" width="30" height="1" fill="#0f172a"/>';
    // Pixel floor contact shadow right under character boots
    $svg .= '<rect x="14" y="39" width="16" height="2" fill="#0b0f19" fill-opacity="0.82"/>';
    $svg .= '<rect x="16" y="38" width="12" height="1" fill="#0b0f19" fill-opacity="0.55"/>';
    // Glowing 16-bit rune pixels around pedestal rim
    $svg .= '<g class="sgd-pixel-pedestal-runes">';
    $svg .= '<rect x="8" y="41" width="2" height="1" fill="' . $rune . '"/>';
    $svg .= '<rect x="12" y="42" width="2" height="1" fill="' . $aura2 . '"/>';
    $svg .= '<rect x="17" y="43" width="3" height="1" fill="' . $rune . '"/>';
    $svg .= '<rect x="24" y="43" width="3" height="1" fill="' . $rune . '"/>';
    $svg .= '<rect x="30" y="42" width="2" height="1" fill="' . $aura2 . '"/>';
    $svg .= '<rect x="34" y="41" width="2" height="1" fill="' . $rune . '"/>';
    $svg .= '<rect x="11" y="39" width="1" height="1" fill="' . $aura1 . '"/>';
    $svg .= '<rect x="32" y="39" width="1" height="1" fill="' . $aura1 . '"/>';
    $svg .= '</g>';
    $svg .= '</g>';

    // 2. PIXEL ELEMENTAL AURA SPARKLES (toggleable via Combat Aura)
    $svg .= '<g class="sgd-pixel-aura-fx">';
    $svg .= '<g class="sgd-px-sparkle sgd-px-sp-1">';
    $svg .= '<rect x="4" y="16" width="1" height="3" fill="' . $aura1 . '"/>';
    $svg .= '<rect x="3" y="17" width="3" height="1" fill="' . $aura1 . '"/>';
    $svg .= '<rect x="4" y="17" width="1" height="1" fill="#ffffff"/>';
    $svg .= '</g>';
    $svg .= '<g class="sgd-px-sparkle sgd-px-sp-2">';
    $svg .= '<rect x="38" y="11" width="1" height="3" fill="' . $aura2 . '"/>';
    $svg .= '<rect x="37" y="12" width="3" height="1" fill="' . $aura2 . '"/>';
    $svg .= '<rect x="38" y="12" width="1" height="1" fill="#ffffff"/>';
    $svg .= '</g>';
    $svg .= '<rect class="sgd-px-mote sgd-px-m-1" x="8" y="32" width="1" height="1" fill="' . $aura1 . '"/>';
    $svg .= '<rect class="sgd-px-mote sgd-px-m-2" x="35" y="28" width="1" height="1" fill="' . $aura2 . '"/>';
    $svg .= '<rect class="sgd-px-mote sgd-px-m-3" x="11" y="8" width="1" height="1" fill="#ffffff"/>';
    $svg .= '<rect class="sgd-px-mote sgd-px-m-4" x="33" y="20" width="1" height="1" fill="' . $aura1 . '"/>';
    $svg .= '<rect class="sgd-px-mote sgd-px-m-5" x="6" y="26" width="1" height="1" fill="' . $aura2 . '"/>';
    $svg .= '</g>';

    // 3. HERO 2-FRAME STEPPED 16-BIT SPRITE BODY
    $svg .= '<g class="sgd-pixel-sprite-wrap">';
    $svg .= '<g class="sgd-pixel-frame sgd-pixel-frame-1">' . $f1_rects . '</g>';
    $svg .= '<g class="sgd-pixel-frame sgd-pixel-frame-2">' . $f2_rects . '</g>';
    $svg .= '</g>';

    $svg .= '</svg>';

    return $svg;
}


// =====================================================================
// 16-BIT CHRONO TRIGGER–STYLE QUEST / TASK / AVATAR ICONS (12 ICONS)
// Same 18x18 beveled SNES pixel window style so they can also be used as Avatars!
// =====================================================================

/**
 * Return definitions for all 12 16-bit Chrono Trigger–style Quest/Avatar icons.
 * Every row is strictly 16 characters wide (16x16 grid inside an 18x18 SNES window).
 */
function sgd_get_pixel_quest_icon_defs() {
    static $icons = null;
    if ( $icons !== null ) {
        return $icons;
    }

    $k = [
        'k' => '#181224', // Deep SNES dark indigo outline
        'w' => '#fffef8', // Pure specular white glint
    ];

    $icons = [
        // 1. MASAMUNE BLADE (Classic Chrono Trigger Katana / Broadsword)
        'masamune' => [
            'label'  => 'Masamune Blade',
            'bg1'    => '#111e3d',
            'bg2'    => '#1f3666',
            'border' => '#60a5fa',
            'palette' => array_merge( $k, [
                'c' => '#bae6fd', // Blade bright steel-cyan
                'b' => '#60a5fa', // Blade mid
                'B' => '#2563eb', // Blade edge shadow
                'g' => '#fde047', // Gold guard bright
                'G' => '#ca8a04', // Gold guard shadow
                'r' => '#ef4444', // Crimson grip wrap
                'R' => '#991b1b', // Crimson dark
            ] ),
            'rows' => [
                '............kkk.',
                '...........kcwk.',
                '..........kcwbk.',
                '.........kcwbBk.',
                '........kcwbBk..',
                '.......kcwbBk...',
                '......kcwbBk....',
                '.....kcwbBk.....',
                '...kkcwbBk......',
                '..kggwbBk.......',
                '...kgGgk........',
                '..krGkggk.......',
                '.krRrk.kk.......',
                '.kRrk...........',
                'kggk............',
                'kkk.............',
            ],
        ],

        // 2. ROYAL QUEST SCROLL (Parchment Scroll with Crimson Seal)
        'scroll' => [
            'label'  => 'Quest Scroll',
            'bg1'    => '#2b1e10',
            'bg2'    => '#4a3319',
            'border' => '#fbbf24',
            'palette' => array_merge( $k, [
                'p' => '#fef3c7', // Parchment light
                'P' => '#e8c47c', // Parchment mid
                'd' => '#b08440', // Parchment shadow
                'l' => '#92400e', // Wood scroll bar
                'g' => '#ffd166', // Gold cap
                'r' => '#ef4444', // Wax seal bright
                'R' => '#991b1b', // Wax seal shadow
                't' => '#6b4c24', // Ink lines
            ] ),
            'rows' => [
                '..kkkkkkkkkkkk..',
                '.kglppppppppglk.',
                '.kglpPPPPPPdglk.',
                '..kkppppppppkk..',
                '...kpppttttPk...',
                '...kpppppppPk...',
                '...kpptttttPk...',
                '...kpppkkppPk...',
                '...kpkrwRkpPk...',
                '...kpkRRRkpPk...',
                '...kppkrRkpPk...',
                '...kppkRkppPk...',
                '..kkppppppppkk..',
                '.kglpPPPPPPdglk.',
                '.kglppppppppglk.',
                '..kkkkkkkkkkkk..',
            ],
        ],

        // 3. EPOCH TIME GATE (Chrono Trigger Pocket Clock / Time Portal)
        'epoch_clock' => [
            'label'  => 'Epoch Time Gate',
            'bg1'    => '#0c1f3a',
            'bg2'    => '#1a3b66',
            'border' => '#38bdf8',
            'palette' => array_merge( $k, [
                'g' => '#fde047', // Gold casing bright
                'G' => '#ca8a04', // Gold casing mid
                'o' => '#78350f', // Gold shadow
                'c' => '#67e8f9', // Time vortex cyan bright
                'C' => '#0284c7', // Time vortex mid
                'b' => '#1e3a8a', // Deep dial
                'r' => '#ef4444', // Clock hand accent
            ] ),
            'rows' => [
                '......kkkk......',
                '.....kggggk.....',
                '......kGGk......',
                '....kkggggkk....',
                '...kgGccccGgk...',
                '..kgGccbbccGgk..',
                '..kgcbwCkbccgk..',
                '..kgcbCCkbccgk..',
                '..kgcbCCkrrCgk..',
                '..kgcbCCCCbcgk..',
                '..kgGccbbccGgk..',
                '...kgGccccGgk...',
                '....kGGGGGGk....',
                '.....koooook....',
                '......kkkk......',
                '................',
            ],
        ],

        // 4. FLAME TECH CRYSTAL (Blazing Fire Orb — Urgent / Hotfix)
        'fire_orb' => [
            'label'  => 'Flame Tech',
            'bg1'    => '#2b0d14',
            'bg2'    => '#59161b',
            'border' => '#fb923c',
            'palette' => array_merge( $k, [
                'y' => '#fef08a', // Inner yellow core
                'o' => '#fb923c', // Bright flame orange
                'r' => '#ef4444', // Mid crimson flame
                'R' => '#991b1b', // Deep flame shadow
            ] ),
            'rows' => [
                '........k.......',
                '.......krk......',
                '......krork.....',
                '.....krrorrk....',
                '....krrooyork...',
                '...krroooyyrrk..',
                '..krrrooywyorrk.',
                '..kRroooyyyorRk.',
                '..kRrooywyyorRk.',
                '..kRroooyyyorRk.',
                '..kRRroooyoorRk.',
                '...kRRrooooorRk.',
                '....kRRRrrRRRk..',
                '.....kRRRRRRk...',
                '......kkkkkk....',
                '................',
            ],
        ],

        // 5. ARCANE MANA CRYSTAL (Faceted Sapphire/Cyan Prism — Tech & Code)
        'ice_crystal' => [
            'label'  => 'Mana Crystal',
            'bg1'    => '#0c1b33',
            'bg2'    => '#1b355e',
            'border' => '#67e8f9',
            'palette' => array_merge( $k, [
                'c' => '#a5f3fc', // Crystal bright highlight
                'C' => '#38bdf8', // Crystal mid cyan
                'b' => '#0284c7', // Crystal facet blue
                'B' => '#1e3a8a', // Crystal deep shadow
            ] ),
            'rows' => [
                '.......kk.......',
                '......kcwk......',
                '.....kccCbk.....',
                '....kccwCCbk....',
                '...kccwCCCbbk...',
                '..kccwCCCCbbBk..',
                '..kccCCCCCCbBk..',
                '..kccCCCCCCbBk..',
                '..kCCbbCCbbBBk..',
                '...kCbbCCbbBk...',
                '....kCbbbbBk....',
                '.....kbbBBk.....',
                '......kBBk......',
                '.......kk.......',
                '................',
                '................',
            ],
        ],

        // 6. GOLDEN TREASURE CHEST (Classic SNES RPG Loot Chest)
        'treasure_chest' => [
            'label'  => 'Treasure Chest',
            'bg1'    => '#291712',
            'bg2'    => '#4a291a',
            'border' => '#ffd700',
            'palette' => array_merge( $k, [
                'g' => '#fde047', // Gold bands bright
                'G' => '#ca8a04', // Gold mid
                'o' => '#78350f', // Gold dark
                'r' => '#dc2626', // Chest crimson wood bright
                'R' => '#991b1b', // Chest wood mid
                'q' => '#5c1414', // Chest wood dark
                'c' => '#67e8f9', // Lock gem glint
            ] ),
            'rows' => [
                '................',
                '..kkkkkkkkkkkk..',
                '.kgggrrrrrrgggk.',
                'kgggrrRRRRrrgggk',
                'kGgrrrrrrrrrrgGk',
                'kGggggggggggggGk',
                'kGGGGggwgggGGGGk',
                'kGrrGggcgggGrrGk',
                'kGRRGggGgggGRRGk',
                'kGRRGggggggGRRGk',
                'kGRRGqRRRRqGRRGk',
                'kGqqGqRRRRqGqqGk',
                'kGqqGqqqqqqGqqGk',
                '.kggggggggggggk.',
                '..kkkkkkkkkkkk..',
                '................',
            ],
        ],

        // 7. ROYAL AEGIS SHIELD (Blue & Gold Paladin Crest Shield)
        'aegis_shield' => [
            'label'  => 'Aegis Shield',
            'bg1'    => '#122242',
            'bg2'    => '#203b6e',
            'border' => '#ffd700',
            'palette' => array_merge( $k, [
                'g' => '#fde047', // Gold rim bright
                'G' => '#ca8a04', // Gold rim mid
                'a' => '#3b82f6', // Shield royal blue light
                'A' => '#1d4ed8', // Shield royal blue mid
                'b' => '#12265c', // Shield deep shadow
                'B' => '#0b183d', // Shield darkest shadow
                'c' => '#67e8f9', // Center jewel
            ] ),
            'rows' => [
                '....kkkkkkkk....',
                '..kkggggggggkk..',
                '.kggaaaaaaaaGgk.',
                '.kgaaaaggAAAAgk.',
                '.kgaaaaggAAAAgk.',
                '.kgaaggwcggAAgk.',
                '.kgaaggccggAAgk.',
                '.kgaaaaggAAAbgk.',
                '..kgaaaggAAbgk..',
                '..kgaaaAAAbBgk..',
                '...kgaAAAbBgk...',
                '....kgaAbBgk....',
                '.....kgGbgk.....',
                '......kGGk......',
                '.......kk.......',
                '................',
            ],
        ],

        // 8. MEGA-ELIXIR POTION FLASK (Classic SNES Emerald Healing Elixir)
        'heal_potion' => [
            'label'  => 'Mega-Elixir',
            'bg1'    => '#0c2920',
            'bg2'    => '#184a38',
            'border' => '#34d399',
            'palette' => array_merge( $k, [
                'l' => '#d97706', // Cork light
                'L' => '#92400e', // Cork shadow
                's' => '#e2e8f0', // Glass neck bright
                'S' => '#94a3b8', // Glass shadow
                'm' => '#6ee7b7', // Elixir bright mint
                'M' => '#10b981', // Elixir emerald mid
                'n' => '#047857', // Elixir deep green
                'g' => '#fde047', // Gold neck ring
            ] ),
            'rows' => [
                '......kkkk......',
                '.....kllLLk.....',
                '.....kllLLk.....',
                '....kssggSSk....',
                '.....ksggSk.....',
                '.....kssSSk.....',
                '....kssmmSSk....',
                '...ksmwmmMMSk...',
                '..ksmwmmmMMMnk..',
                '..ksmmmmmMMMnk..',
                '..ksmmMMMMMMnk..',
                '..ksmMMMMMMnnk..',
                '...kMMnnnnnnk...',
                '....knnnnnnk....',
                '.....kkkkkk.....',
                '................',
            ],
        ],

        // 9. NU / MYSTIC SLIME MASCOT (Chrono Trigger Nu-inspired cute blue mascot — awesome as Avatar!)
        'slime_boss' => [
            'label'  => 'Mystic Nu',
            'bg1'    => '#161b3a',
            'bg2'    => '#2b2d5e',
            'border' => '#38bdf8',
            'palette' => array_merge( $k, [
                'c' => '#7dd3fc', // Nu highlight cyan-blue
                'b' => '#38bdf8', // Nu body sky blue
                'B' => '#0284c7', // Nu mid shadow
                'd' => '#1e3a8a', // Nu deep shadow
                'p' => '#f472b6', // Cute pink cheeks
                'y' => '#fde047', // Tiny gold star tuft
            ] ),
            'rows' => [
                '.......kk.......',
                '......kyyk......',
                '....kkkkkkkk....',
                '...kccbbbbbbk...',
                '..kccbbbbbbbBk..',
                '.kcwbbbbbbbbbBk.',
                '.kcbwkbbbbwkBBk.',
                '.kcbkkbbbbkkBBk.',
                '.kcpbbbbbbbbpBk.',
                '.kcbBBBBbbbbBBk.',
                '.kcbBbbbbbbBBdk.',
                '..kBBBBBBBBddk..',
                '..kBBddBBddBBk..',
                '...kddk..kddk...',
                '...kkkk..kkkk...',
                '................',
            ],
        ],

        // 10. CRIMSON WYRM CREST (Fierce 16-bit Dragon Emblem — S-Rank Raid / Boss Avatar)
        'dragon_crest' => [
            'label'  => 'Crimson Wyrm',
            'bg1'    => '#260b12',
            'bg2'    => '#521520',
            'border' => '#f87171',
            'palette' => array_merge( $k, [
                'g' => '#fde047', // Golden horns & fangs
                'G' => '#ca8a04', // Horn shadow
                'r' => '#f87171', // Scale bright
                'R' => '#dc2626', // Scale crimson mid
                'q' => '#7f1d1d', // Scale dark
                'y' => '#fef08a', // Blazing eye
                'o' => '#f97316', // Fire breath
            ] ),
            'rows' => [
                '.kk..........kk.',
                'kggk..kkkk..kggk',
                '.kGgkkrrRRkkGgk.',
                '..kGrrRRRRrrGk..',
                '..krrRRRRRRrrk..',
                '.krrRkkRRkkRrrk.',
                '.krRkykRRkykRrk.',
                '.krRRkkRRkkRRrk.',
                '..kRRRRqqRRRRk..',
                '..krRRqooqrRRk..',
                '...kRgkoookgRk..',
                '...kRqkoooqQRk..',
                '....kqqkkqqqk...',
                '.....kqqqqqk....',
                '......kkkkk.....',
                '................',
            ],
        ],

        // 11. HERO'S MEDAL (Chrono Trigger Hero's Medal — Radiant Star & Crimson Ribbon)
        'star_medal' => [
            'label'  => 'Hero Medal',
            'bg1'    => '#241838',
            'bg2'    => '#422259',
            'border' => '#ffd700',
            'palette' => array_merge( $k, [
                'g' => '#fef08a', // Gold bright highlight
                'G' => '#f59e0b', // Gold mid
                'o' => '#b45309', // Gold shadow
                'r' => '#ef4444', // Ribbon bright red
                'R' => '#991b1b', // Ribbon shadow
            ] ),
            'rows' => [
                '.......kk.......',
                '......kggk......',
                '......kgGk......',
                '.kkkkkggGokkkkk.',
                'kggggggwGGoooooK',
                '.kggggggggGooGk.',
                '..kggGGGGGGook..',
                '...kgGGGGGGok...',
                '..kggGokkoGggk..',
                '..kGok.kk.koGk..',
                '..kkk.krRk.kkk..',
                '.....krRRrk.....',
                '....krRkkRrk....',
                '....kRk..kRk....',
                '....kk....kk....',
                '................',
            ],
        ],

        // 12. EPOCH WING (Sweeping Silver-Gold Wing Crest — Launch & Delivery)
        'airship_wing' => [
            'label'  => 'Epoch Wing',
            'bg1'    => '#112240',
            'bg2'    => '#1d4473',
            'border' => '#93c5fd',
            'palette' => array_merge( $k, [
                's' => '#f8fafc', // Feather white bright
                'S' => '#cbd5e1', // Feather silver mid
                'm' => '#64748b', // Feather steel shadow
                'g' => '#fde047', // Gold trim bright
                'G' => '#ca8a04', // Gold trim shadow
                'c' => '#38bdf8', // Sky jewel
            ] ),
            'rows' => [
                '..........kkkkk.',
                '........kkssSSk.',
                '......kksssSSmk.',
                '.....kssssSSmk..',
                '....ksssSSSmk...',
                '...kgggSSSmk....',
                '..kgcggSSmk.....',
                '..kggGssSSmk....',
                '..kGGssssSSk....',
                '...kssssSSmk....',
                '....kssSSmk.....',
                '.....kSSmk......',
                '......kmmk......',
                '.......kk.......',
                '................',
                '................',
            ],
        ],
    ];

    // Fix accidental uppercase 'K' typo on star_medal row 4 & dragon_crest 'Q' -> 'q' on row 11
    $icons['star_medal']['rows'][4]    = 'kggggggwGGoooook';
    $icons['dragon_crest']['rows'][11] = '...kRqkoooqRRk..';

    return $icons;
}

/**
 * Return key => label list of all 16-bit Chrono Trigger Quest / Avatar icons.
 */
function sgd_get_quest_icon_options() {
    $defs = sgd_get_pixel_quest_icon_defs();
    $opts = [];
    foreach ( $defs as $key => $def ) {
        $opts[ $key ] = $def['label'];
    }
    return $opts;
}

/**
 * Sanitize a quest icon key (returns '' if empty/auto or unrecognized).
 */
function sgd_sanitize_quest_icon( $icon_key ) {
    $clean = sanitize_key( (string) $icon_key );
    if ( $clean === '' ) {
        return '';
    }
    $defs = sgd_get_pixel_quest_icon_defs();
    return isset( $defs[ $clean ] ) ? $clean : '';
}

/**
 * Render a crisp 16-bit Chrono Trigger–style Quest / Avatar icon SVG (18x18 SNES beveled frame).
 *
 * @param string $icon_key    Canonical icon key (e.g. masamune, scroll, epoch_clock...)
 * @param int    $size        Display width & height in px.
 * @param string $extra_class Optional extra CSS class.
 * @return string             Inline SVG HTML (or empty string if invalid key).
 */
function sgd_render_pixel_quest_icon( $icon_key, $size = 36, $extra_class = '' ) {
    $clean = sgd_sanitize_quest_icon( $icon_key );
    if ( $clean === '' ) {
        return '';
    }
    $defs = sgd_get_pixel_quest_icon_defs();
    $def  = $defs[ $clean ];

    $size  = max( 16, (int) $size );
    $cls   = trim( 'sgd-pixel-quest-icon-svg sgd-pixel-portrait-svg sgd-pixel-qicon-' . esc_attr( $clean ) . ' ' . esc_attr( $extra_class ) );
    $rects = sgd_pixel_rows_to_rects( $def['rows'], $def['palette'], 1, 1 );

    $bg1 = $def['bg1'];
    $bg2 = $def['bg2'];
    $bdr = $def['border'];

    $svg  = '<svg class="' . $cls . '" viewBox="0 0 18 18" width="' . $size . '" height="' . $size . '" shape-rendering="crispEdges" role="img" aria-label="' . esc_attr( $def['label'] ) . '">';
    // Identical 16-bit SNES two-tone beveled portrait window so quest icons match character avatars 1:1
    $svg .= '<rect x="1" y="1" width="16" height="16" fill="' . $bg1 . '"/>';
    $svg .= '<rect x="1" y="9" width="16" height="8" fill="' . $bg2 . '"/>';
    $svg .= '<rect x="2" y="8" width="2" height="1" fill="' . $bg2 . '"/>';
    $svg .= '<rect x="6" y="8" width="2" height="1" fill="' . $bg2 . '"/>';
    $svg .= '<rect x="10" y="8" width="2" height="1" fill="' . $bg2 . '"/>';
    $svg .= '<rect x="14" y="8" width="2" height="1" fill="' . $bg2 . '"/>';
    $svg .= '<rect x="2" y="2" width="1" height="1" fill="#ffffff" fill-opacity="0.22"/>';
    $svg .= '<rect x="15" y="2" width="1" height="1" fill="#ffffff" fill-opacity="0.16"/>';
    // 16x16 icon pixels
    $svg .= $rects;
    // Crisp 1px SNES frame border with dark corner pixels
    $svg .= '<rect x="1" y="0" width="16" height="1" fill="' . $bdr . '"/>';
    $svg .= '<rect x="1" y="17" width="16" height="1" fill="' . $bdr . '"/>';
    $svg .= '<rect x="0" y="1" width="1" height="16" fill="' . $bdr . '"/>';
    $svg .= '<rect x="17" y="1" width="1" height="16" fill="' . $bdr . '"/>';
    $svg .= '<rect x="0" y="0" width="1" height="1" fill="#181224"/>';
    $svg .= '<rect x="17" y="0" width="1" height="1" fill="#181224"/>';
    $svg .= '<rect x="0" y="17" width="1" height="1" fill="#181224"/>';
    $svg .= '<rect x="17" y="17" width="1" height="1" fill="#181224"/>';
    $svg .= '</svg>';

    return $svg;
}

/**
 * Render an interactive 16-bit Chrono Trigger Quest Icon Picker for Admin/Manager forms.
 * Uses native <input type="radio"> inside <label> so form submission works reliably even without JS.
 *
 * @param string $input_name   Form field name (e.g. 'task_icon')
 * @param string $selected_key Currently selected icon key ('' for none/default)
 * @param string $picker_id    Optional HTML id for JS targeting (e.g. modal picker)
 * @param bool   $compact      Compact layout for inline/sidebar widgets
 * @return string              HTML markup
 */
function sgd_render_pixel_icon_picker( $input_name = 'task_icon', $selected_key = '', $picker_id = '', $compact = false ) {
    $defs     = sgd_get_pixel_quest_icon_defs();
    $selected = sgd_sanitize_quest_icon( $selected_key );
    $uid      = $picker_id ? sanitize_html_class( $picker_id ) : ( 'sgd-qicon-picker-' . wp_rand( 1000, 9999 ) );
    $icon_sz  = $compact ? 28 : 36;
    $wrap_cls = 'sgd-qicon-picker' . ( $compact ? ' sgd-qicon-picker-compact' : '' );

    $html  = '<div class="' . esc_attr( $wrap_cls ) . '" id="' . esc_attr( $uid ) . '" data-picker-id="' . esc_attr( $uid ) . '">';

    // "Auto / Default" option
    $is_none = ( $selected === '' );
    $html .= '<label class="sgd-qicon-choice sgd-qicon-none' . ( $is_none ? ' active' : '' ) . '" data-icon-key="" title="Default 16-Bit Icon (Auto)" onclick="if(window.sgdSelectQuestIcon)window.sgdSelectQuestIcon(this)">';
    $html .= '<input type="radio" class="sgd-qicon-radio-input" name="' . esc_attr( $input_name ) . '" value=""' . ( $is_none ? ' checked="checked"' : '' ) . '>';
    $html .= '<span class="sgd-qicon-none-box">AUTO</span>';
    if ( ! $compact ) {
        $html .= '<span class="sgd-qicon-label">Default</span>';
    }
    $html .= '</label>';

    // All 12 16-bit Chrono Trigger Icons
    foreach ( $defs as $key => $def ) {
        $is_act = ( $selected === $key );
        $html .= '<label class="sgd-qicon-choice' . ( $is_act ? ' active' : '' ) . '" data-icon-key="' . esc_attr( $key ) . '" title="' . esc_attr( $def['label'] ) . ' (16-Bit)" onclick="if(window.sgdSelectQuestIcon)window.sgdSelectQuestIcon(this)">';
        $html .= '<input type="radio" class="sgd-qicon-radio-input" name="' . esc_attr( $input_name ) . '" value="' . esc_attr( $key ) . '"' . ( $is_act ? ' checked="checked"' : '' ) . '>';
        $html .= '<span class="sgd-pixel-portrait-wrap">' . sgd_render_pixel_quest_icon( $key, $icon_sz ) . '</span>';
        if ( ! $compact ) {
            $html .= '<span class="sgd-qicon-label">' . esc_html( $def['label'] ) . '</span>';
        }
        $html .= '</label>';
    }

    $html .= '</div>';
    return $html;
}


// =====================================================================
// 16-BIT CHRONO TRIGGER BATTLE SLASH ANIMATION GRAPHICS
// =====================================================================

/**
 * Class-specific Chrono Trigger–inspired Tech names & blade colors for the completion slash.
 */
function sgd_get_class_slash_tech( $rpg_class = 'warrior' ) {
    $techs = [
        'paladin' => [
            'tech'    => 'LUMINAIRE SLASH',
            'primary' => '#fff59d',
            'trail'   => '#fbbf24',
            'edge'    => '#f97316',
        ],
        'warrior' => [
            'tech'    => 'CYCLONE SLASH',
            'primary' => '#ffffff',
            'trail'   => '#38bdf8',
            'edge'    => '#2563eb',
        ],
        'mage' => [
            'tech'    => 'DARK MATTER SLASH',
            'primary' => '#f5d0fe',
            'trail'   => '#c084fc',
            'edge'    => '#6d28d9',
        ],
        'hunter' => [
            'tech'    => 'WINDPIERCE SLASH',
            'primary' => '#d1fae5',
            'trail'   => '#34d399',
            'edge'    => '#059669',
        ],
        'shaman' => [
            'tech'    => 'THUNDER CLAW SLASH',
            'primary' => '#fef08a',
            'trail'   => '#00e5ff',
            'edge'    => '#0284c7',
        ],
    ];
    return $techs[ $rpg_class ] ?? $techs['warrior'];
}

/**
 * Render the 16-bit full-body hero sprite (without pedestal) for the Battle Slash stage.
 */
function sgd_render_pixel_hero_battle_svg( $rpg_class = 'warrior', $size = 136 ) {
    $sprites = sgd_get_pixel_sprite_defs();
    $key = isset( $sprites[ $rpg_class ] ) ? $rpg_class : 'warrior';
    $def = $sprites[ $key ];

    $norm = function( array $rows ) {
        $out = [];
        foreach ( $rows as $r ) {
            $len = strlen( $r );
            if ( $len < 32 ) {
                $r .= str_repeat( '.', 32 - $len );
            } elseif ( $len > 32 ) {
                $r = substr( $r, 0, 32 );
            }
            $out[] = $r;
        }
        return $out;
    };

    $f1 = sgd_pixel_rows_to_rects( $norm( $def['frame1'] ), $def['palette'], 0, 0 );
    $f2 = sgd_pixel_rows_to_rects( $norm( $def['frame2'] ), $def['palette'], 0, 0 );
    $size = max( 64, (int) $size );
    $height = (int) round( $size * ( 38 / 32 ) );

    $svg  = '<svg class="sgd-pixel-hero-svg sgd-battle-hero-svg" viewBox="0 0 32 38" width="' . $size . '" height="' . $height . '" shape-rendering="crispEdges" aria-hidden="true">';
    $svg .= '<g class="sgd-pixel-frame sgd-pixel-frame-1">' . $f1 . '</g>';
    $svg .= '<g class="sgd-pixel-frame sgd-pixel-frame-2">' . $f2 . '</g>';
    $svg .= '</svg>';

    return $svg;
}

/**
 * Render a crisp 16-bit SNES diagonal sword slash arc SVG (24x24 pixel grid).
 */
function sgd_render_pixel_slash_arc_svg( $rpg_class = 'warrior' ) {
    $tech = sgd_get_class_slash_tech( $rpg_class );
    $pal = [
        'w' => $tech['primary'],
        'c' => $tech['trail'],
        'b' => $tech['edge'],
    ];

    // Primary sweeping crescent slash (top-right to bottom-left)
    $slash1 = [
        '...................bb...',
        '..................bwwb..',
        '.................bcwwb..',
        '................bccwwb..',
        '...............bccwwwb..',
        '..............bccwwwcb..',
        '.............bccwwwccb..',
        '............bccwwwccbb..',
        '...........bccwwwccbb...',
        '..........bccwwwccbb....',
        '.........bccwwwccbb.....',
        '........bccwwwccbb......',
        '.......bccwwwccbb.......',
        '......bccwwwccbb........',
        '.....bccwwwccbb.........',
        '....bccwwwccbb..........',
        '...bccwwwccbb...........',
        '..bccwwwccbb............',
        '..bcwwwccbb.............',
        '..bwwwccbb..............',
        '.bwwccbb................',
        '.bwcbb..................',
        '..bb....................',
        '........................',
    ];

    // Counter cross-slash (top-left to bottom-right)
    $slash2 = [
        '........................',
        '....bb..................',
        '...bwwb.................',
        '....bcwwb...............',
        '.....bcwwb..............',
        '......bcwwcb............',
        '.......bcwwcb...........',
        '........bcwwcb..........',
        '.........bcwwcb.........',
        '..........bcwwcb........',
        '...........bcwwcb.......',
        '............bcwwcb......',
        '.............bcwwcb.....',
        '..............bcwwcb....',
        '...............bcwwcb...',
        '................bcwwcb..',
        '.................bcwwb..',
        '..................bwwb..',
        '...................bb...',
        '........................',
        '........................',
        '........................',
        '........................',
        '........................',
    ];

    $r1 = sgd_pixel_rows_to_rects( $slash1, $pal, 0, 0 );
    $r2 = sgd_pixel_rows_to_rects( $slash2, $pal, 0, 0 );

    $svg  = '<svg class="sgd-battle-slash-svg" viewBox="0 0 24 24" width="160" height="160" shape-rendering="crispEdges" aria-hidden="true">';
    $svg .= '<g class="sgd-slash-arc-1">' . $r1 . '</g>';
    $svg .= '<g class="sgd-slash-arc-2">' . $r2 . '</g>';
    $svg .= '</svg>';

    return $svg;
}


// =====================================================================
// 16-BIT CHRONO TRIGGER PROJECT BOSS AVATARS (32x32, 2-FRAME ANIMATED)
// =====================================================================

/**
 * Available 16-bit Chrono Trigger–style Project Boss avatars.
 */
function sgd_get_project_boss_options() {
    return [
        'iron_golem' => [
            'key'     => 'iron_golem',
            'name'    => 'Golem Konstruksi',
            'title'   => 'Titan Baja & Beton',
            'accent'  => '#f59e0b',
            'aura'    => 'rgba(245, 158, 11, 0.45)',
            'bg1'     => '#26180f',
            'bg2'     => '#4a2912',
        ],
        'sky_titan' => [
            'key'     => 'sky_titan',
            'name'    => 'Titan Menara',
            'title'   => 'Penjaga Kristal Langit',
            'accent'  => '#38bdf8',
            'aura'    => 'rgba(56, 189, 248, 0.45)',
            'bg1'     => '#0c1d3d',
            'bg2'     => '#1e3a8a',
        ],
        'mecha_crane' => [
            'key'     => 'mecha_crane',
            'name'    => 'Mecha Derek',
            'title'   => 'Automaton Proyek Berat',
            'accent'  => '#ef4444',
            'aura'    => 'rgba(239, 68, 68, 0.45)',
            'bg1'     => '#2b0f16',
            'bg2'     => '#5c1824',
        ],
        'citadel_dragon' => [
            'key'     => 'citadel_dragon',
            'name'    => 'Naga Benteng',
            'title'   => 'Pelindung Kubah Zamrud',
            'accent'  => '#10b981',
            'aura'    => 'rgba(16, 185, 129, 0.45)',
            'bg1'     => '#092920',
            'bg2'     => '#14533c',
        ],
    ];
}

/**
 * Normalize a 2D pixel grid array to exact width.
 */
function sgd_normalize_pixel_grid( array $rows, $width ) {
    $out = [];
    foreach ( $rows as $r ) {
        $len = strlen( $r );
        if ( $len < $width ) {
            $r .= str_repeat( '.', $width - $len );
        } elseif ( $len > $width ) {
            $r = substr( $r, 0, $width );
        }
        $out[] = $r;
    }
    return $out;
}

/**
 * 16-bit Chrono Trigger–style Boss Sprite definitions (32x32, 2 frames).
 */
function sgd_get_project_boss_sprite_defs() {
    static $defs = null;
    if ( $defs !== null ) {
        return $defs;
    }

    $k = '#140e1f'; // Deep SNES indigo-black outline

    // 1. IRON GOLEM (Lavos / Golem Twins inspired armored stone-steel construction titan)
    $golem_pal = [
        'k' => $k,
        's' => '#cbd5e1', // steel highlight
        'S' => '#64748b', // steel mid
        'd' => '#334155', // steel shadow
        'g' => '#fde047', // gold highlight
        'G' => '#d97706', // amber gold
        'r' => '#ef4444', // glowing red eye
        'o' => '#fb923c', // core magma glow
        'w' => '#fffbeb', // specular bright
        'b' => '#78350f', // bronze shadow
    ];
    $golem_f1 = [
        '..........kkkk....kkkk..........',
        '.........kgGGgk..kgGGgk.........',
        '........kGssSSk..kSSssGk........',
        '........kSddddkkkkddddSk........',
        '.......kSssSSSSSSSSSSssSk.......',
        '......kSsdSggggggggggSdsSk......',
        '......kSddkrrrrrrrrrrkddSk......',
        '......kSddkrwwkddkwwrkddSk......',
        '.......kSdkrrrrrrrrrrkdSk.......',
        '.....kkkSddkkkkkkkkkkddSkkk.....',
        '...kkggGddddSssssssSddddGggkk...',
        '..kggGGSddddSSddddSSddddSGGggk..',
        '.kGGbbSSsSSSSkoooookSSSSsSSbbGk.',
        '.kGbddSSsSSkkoowwookkSSsSSddbGk.',
        '.kGdddSSsSSkoowwwwookSSsSSdddGk.',
        'kSddddSSsSSkkoowwookkSSsSSddddSk',
        'kSssddSSdSSSkoooookSSSdSSddssSk.',
        'kSssddSSdSSSSkkkkkkSSSSdSSddssSk',
        'kSddddSSddSSggggggggSSddSSddddSk',
        '.kddddkSdddSGGGGGGGGSdddSkddddk.',
        '.kGGggkSdddSddddddddSdddSkggGGk.',
        '.kGbbGk.kSSddddddddddSSk.kGbbGk.',
        '..kkkk..kSSsSSkkkkSSsSSk..kkkk..',
        '........kSSsSSk..kSSsSSk........',
        '.......kSSddSSk..kSSddSSk.......',
        '.......kSdddSSk..kSSdddSk.......',
        '......kGggddSSk..kSSddggGk......',
        '......kGbbddSSk..kSSddbbGk......',
        '.....kSSddddddk..kddddddSSk.....',
        '.....kddddddddk..kddddddddk.....',
        '.....kkkkkkkkkk..kkkkkkkkkk.....',
        '................................',
    ];
    $golem_f2 = [
        '................................',
        '..........kkkk....kkkk..........',
        '.........kgGGgk..kgGGgk.........',
        '........kGssSSk..kSSssGk........',
        '........kSddddkkkkddddSk........',
        '.......kSssSSSSSSSSSSssSk.......',
        '......kSsdSggggggggggSdsSk......',
        '......kSddkrrrrrrrrrrkddSk......',
        '......kSddkrwwkddkwwrkddSk......',
        '.......kSdkrrrrrrrrrrkdSk.......',
        '....kkkkSddkkkkkkkkkkddSkkkk....',
        '..kkggGGddddSssssssSddddGGggkk..',
        '.kggGGSSddddSSddddSSddddSSGGggk.',
        'kGGbbSSSssSSkoowwookSSssSSSbbGGk',
        'kGbddSSSssSkowwwwwokSSssSSSddbGk',
        'kGdddSSSssSSkoowwookSSssSSSdddGk',
        'kSddddSSdSSSkoooookSSSdSSddddSk.',
        'kSssddSSdSSSSkkkkkkSSSSdSSddssSk',
        '.kssddkSddSSggggggggSSddSkddssk.',
        '.kddddkSdddSGGGGGGGGSdddSkddddk.',
        '.kGGggkSdddSddddddddSdddSkggGGk.',
        '..kkkk..kSSddddddddddSSk..kkkk..',
        '........kSSsSSkkkkSSsSSk........',
        '.......kSSsSSk....kSSsSSk.......',
        '.......kSSddSSk..kSSddSSk.......',
        '......kSddddSSk..kSSddddSk......',
        '......kGggddSSk..kSSddggGk......',
        '.....kGGbbddSSk..kSSddbbGGk.....',
        '.....kSSddddddk..kddddddSSk.....',
        '.....kddddddddk..kddddddddk.....',
        '.....kkkkkkkkkk..kkkkkkkkkk.....',
        '................................',
    ];

    // 2. SKY TITAN (Giga Gaia / Magus floating fortress guardian with crystal core & energy pylons)
    $sky_pal = [
        'k' => $k,
        'c' => '#67e8f9', // cyan glow
        'C' => '#0284c7', // deep cyan
        'b' => '#3b82f6', // royal blue
        'B' => '#1e3a8a', // navy armor
        'd' => '#0f172a', // midnight shadow
        'w' => '#f8fafc', // pure white crystal
        'g' => '#fde047', // gold trim
        'G' => '#ca8a04', // dark gold
        'p' => '#a855f7', // arcane purple
    ];
    $sky_f1 = [
        '..............kkkk..............',
        '.............kcccck.............',
        '............kcwwwwck............',
        '...........kcwccccwck...........',
        '....kkk....kCCbbbbCCk....kkk....',
        '...kccck..kBggBBBBggBk..kccck...',
        '..kcwwwck.kBGBddddBGBk.kcwwwck..',
        '..kccCcck.kBdkcccckdBk.kccCcck..',
        '...kCBck..kBdkcwwckdBk..kCBck...',
        '...kBBBk..kBddkkkkddBk..kBBBk...',
        '..kBgggBkkBBggggggggBBkkBgggBk..',
        '.kBGBBBGBBbbBBBBBBBBbbBBGBBBGBk.',
        '.kBBdBBBbbBBkcccccckBBbbBBBdBBk.',
        'kBBddBBbbBBkcwwwwwwckBBbbBBddBBk',
        'kBdddBBbBBBkcwccccwckBBBbBBdddBk',
        'kBdddBBbBBBkccCwwCcckBBBbBBdddBk',
        '.kBddBBbbBBkkcccccckkBBbbBBddBk.',
        '..kBdkBbbbBBBkCCCCkBBBbbbBkdBk..',
        '...kk.kBbbbBBggggggBBbbbBk.kk...',
        '......kBBbBBBGGGGGGbbBbBBk......',
        '.......kBBBBddddddddBBBBk.......',
        '.......kBppBddccccddBppBk.......',
        '........kppBBdcwwcdBBppk........',
        '........kBBpBBccccBBpBBk........',
        '.........kBBBBkkkkBBBBk.........',
        '..........kBBk.kk.kBBk..........',
        '...........kk.kcck.kk...........',
        '..............kCCk..............',
        '...............kk...............',
        '.............kcccck.............',
        '............kCkkkkCk............',
        '................................',
    ];
    $sky_f2 = [
        '................................',
        '..............kkkk..............',
        '.............kcccck.............',
        '...kkk......kcwwwwck......kkk...',
        '..kccck....kcwccccwck....kccck..',
        '.kcwwwck..kCCbbbbCCk..kcwwwck...',
        '.kccCcck..kBggBBBBggBk..kccCcck.',
        '..kCBck...kBGBddddBGBk...kCBck..',
        '..kBBBk...kBdkcccckdBk...kBBBk..',
        '.kBgggBk..kBdkcwwckdBk..kBgggBk.',
        '.kBGBBBGkkBBddkkkkddBBkkGBBBGBk.',
        'kBBdBBBBBBbbggggggggbbBBBBBBdBBk',
        'kBdddBBbbBBkcccccccckBBbbBBdddBk',
        'kBdddBBbBBkcwwwwwwwwckBBbBBdddBk',
        '.kBddBBbBBkcwccccccwckBBbBBddBk.',
        '..kBdBBbbBBkccCwwCcckBBbbBBdBk..',
        '...kk.kBbbBBkkcccckkBBbbBk.kk...',
        '......kBbbbBBkCCCCkBBbbbBk......',
        '.......kBBbBBggggggBBbBBk.......',
        '.......kBBBBGGGGGGGGBBBBk.......',
        '........kBBBddddddddBBBk........',
        '........kBppBddccddBppBk........',
        '.........kppBBcwwcBBppk.........',
        '.........kBBpBBccBBpBBk.........',
        '..........kBBBkkkkBBBk..........',
        '...........kBk.kk.kBk...........',
        '............k.kcck.k............',
        '..............kcwk..............',
        '..............kCCk..............',
        '...............kk...............',
        '...........kcccccccck...........',
        '................................',
    ];

    // 3. MECHA CRANE (Robo / Black Tyrano steampunk construction mech boss)
    $mecha_pal = [
        'k' => $k,
        'y' => '#facc15', // industrial yellow
        'Y' => '#ca8a04', // yellow shadow
        'r' => '#ef4444', // laser red
        'R' => '#991b1b', // crimson metal
        's' => '#e2e8f0', // chrome light
        'S' => '#64748b', // gunmetal
        'd' => '#1e293b', // dark iron
        'w' => '#ffffff', // flash white
        'o' => '#f97316', // warning orange
    ];
    $mecha_f1 = [
        '........kkkk........kkkk........',
        '.......kyyyyk......kyyyyk.......',
        '.......kyYkyk......kykYyk.......',
        '......kSSSkkkkkkkkkkkkSSSk......',
        '.....kSsssSyyyyyyyyyySsssSk.....',
        '.....kSdddSyYYYYYYYYySdddSk.....',
        '.....kSdddkddddddddddkdddSk.....',
        '.....kSddkdrrrrrrrrrrkdddSk.....',
        '.....kSddkdrwwrrrrwwrkdddSk.....',
        '......kSddkddddddddddkddSk......',
        '..kkkkkSssSkkkkkkkkkkSssSkkkkk..',
        '.kyYYykSSSSsSyyyyyySsSSSSkyYYyk.',
        'kyYkkYykSSddSyyyyyySddSSkyYkkYyk',
        'kYyyyyYkSdddSyRRRRySdddSkYyyyyYk',
        'kYddddYkSssSyrwwwwrySssSkYddddYk',
        'kSssssSkSddSyroooorySddSkSssssSk',
        'kSddddSkSddSyRRRRRRySddSkSddddSk',
        '.kSddSk.kSSddyyyyyyddSSk.kSddSk.',
        '.kSssSk.kSSddddddddddSSk.kSssSk.',
        '.kRRRRk..kSSsSSkkSSsSSk..kRRRRk.',
        '.kRwwRk..kSSdSSkkSSdSSk..kRwwRk.',
        '..kkkk...kSdddSkkSdddSk...kkkk..',
        '........kSddddSkkSddddSk........',
        '........kyyyyyk..kyyyyyk........',
        '.......kyYYYYyk..kyYYYYyk.......',
        '.......kSddddSk..kSddddSk.......',
        '......kSSddddSk..kSddddSSk......',
        '......kRddddSSk..kSSddddRk......',
        '.....kRRddddddk..kddddddRRk.....',
        '.....kddddddddk..kddddddddk.....',
        '.....kkkkkkkkkk..kkkkkkkkkk.....',
        '................................',
    ];
    $mecha_f2 = [
        '................................',
        '........kkkk........kkkk........',
        '.......kyyyyk......kyyyyk.......',
        '.......kyYkyk......kykYyk.......',
        '......kSSSkkkkkkkkkkkkSSSk......',
        '.....kSsssSyyyyyyyyyySsssSk.....',
        '.....kSdddSyYYYYYYYYySdddSk.....',
        '.....kSdddkddddddddddkdddSk.....',
        '.....kSddkdrrrrrrrrrrkdddSk.....',
        '.....kSddkdrrwwrrwwrrkdddSk.....',
        '.kkkkkkSssSkkkkkkkkkkSssSkkkkkk.',
        'kyYYyykSSSSsSyyyyyySsSSSSkyyYYyk',
        'kYkkYykSSdddSyyyyyySdddSSkyYkkYk',
        'kYyyyykSddddSyRRRRySddddSkYyyyyk',
        'kYddddkSsssSyrwwwwrySsssSkYddddk',
        'kSsssskSdddSyroooorySdddSkSssssk',
        '.kSddSk.kSSdSyRRRRySdSSk.kSddSk.',
        '.kSssSk.kSSddyyyyyyddSSk.kSssSk.',
        '.kRRRRk.kSSddddddddddSSk.kRRRRk.',
        '.kRwwRk..kSSsSSkkSSsSSk..kRwwRk.',
        '..kkkk...kSSdSSkkSSdSSk...kkkk..',
        '.........kSdddSkkSdddSk.........',
        '........kSddddSkkSddddSk........',
        '.......kyyyyyyk..kyyyyyyk.......',
        '.......kyYYYYyk..kyYYYYyk.......',
        '......kSSddddSk..kSddddSSk......',
        '......kRddddSSk..kSSddddRk......',
        '.....kRRddddddk..kddddddRRk.....',
        '.....kddddddddk..kddddddddk.....',
        '.....kkkkkkkkkk..kkkkkkkkkk.....',
        '................................',
        '................................',
    ];

    // 4. CITADEL DRAGON (Armored emerald & gold fortress wyrm boss)
    $dragon_pal = [
        'k' => $k,
        'e' => '#34d399', // emerald highlight
        'E' => '#059669', // emerald mid
        'd' => '#064e3b', // dark jade
        'g' => '#fde047', // gold horn/crest
        'G' => '#b45309', // gold shadow
        'r' => '#fbbf24', // fierce amber eye
        'w' => '#ffffff', // tooth/fang white
        's' => '#cbd5e1', // masonry armor
        'S' => '#475569', // masonry shadow
    ];
    $dragon_f1 = [
        '......kkk..............kkk......',
        '.....kgggk............kgggk.....',
        '....kgGGgk....kkkk....kgGGgk....',
        '....kGddgk..kkeEEekk..kgddGk....',
        '...keEEEdkkkeEEEEEEekkkdEEEek...',
        '..keEddddEeEEggggggEEeEddddEek..',
        '.keEdEEEEeEEgGGGGGGgEEeEEEEdEek.',
        '.keEdEkkEeEdrwkddkwrdEeEkkEdEek.',
        '.kEEdE..kEEerrkddkrreEEk..EdEEk.',
        '..kddk..kEEEddddddddEEEk..kddk..',
        '........kEEkwkeeeeekwkEk........',
        '.......kssSEkkkkkkkkESssk.......',
        '......kssSSSEEEEEEEESSSssk......',
        '.....ksSSddSEggggggESddSSsk.....',
        '....keESdddSEgGGGGgESdddSEek....',
        '...keEESdddSEggggggESdddSEEek...',
        '..keEEdSssSSEgGGGGgESSssSdEEek..',
        '..kEEdkSddSSEggggggESSddSkdEEk..',
        '...kk..kSSdSSEEEEEESSdSSk..kk...',
        '.......kSSddSEEEEEESddSSk.......',
        '.......kSdddSddEEddSdddSk.......',
        '......kEEdddSddEEddSdddEEk......',
        '......kEEdSSkddEEddkSSdEEk......',
        '.....kEEdSSk.kddddk.kSSdEEk.....',
        '.....kddSSk..kggggk..kSSddk.....',
        '....kggSSk...kGGGGk...kSSggk....',
        '....kGGSk.....kkkk.....kSGGk....',
        '....kddSk..............kSddk....',
        '...kggddk..............kddggk...',
        '...kddddk..............kddddk...',
        '...kkkkkk..............kkkkkk...',
        '................................',
    ];
    $dragon_f2 = [
        '....kkk..................kkk....',
        '...kgggk................kgggk...',
        '..kgGGgk......kkkk......kgGGgk..',
        '..kGddgk....kkeEEekk....kgddGk..',
        '.keEEEdkkk.keEEEEEEek.kkkdEEEek.',
        'keEddddEeEkeEggggggEekEeEddddEek',
        'keEdEEEEeEEegGGGGGGgeEEeEEEEdEek',
        '.kEEdEkkEeEdrwkddkwrdEeEkkEdEEk.',
        '..kddk..kEEerrkddkrreEEk..kddk..',
        '........kEEEddddddddEEEk........',
        '........kEEkwkeeeeekwkEk........',
        '.......kssSEkkkkkkkkESssk.......',
        '......kssSSSEEEEEEEESSSssk......',
        '.....ksSSddSEggggggESddSSsk.....',
        '....keESdddSEgGGGGgESdddSEek....',
        '...keEESdddSEggggggESdddSEEek...',
        '...kEEdSssSSEgGGGGgESSssSdEEk...',
        '....kk.kSddSEggggggESddSk.kk....',
        '.......kSSdSSEEEEEESSdSSk.......',
        '.......kSSddSEEEEEESddSSk.......',
        '......kEEdddSddEEddSdddEEk......',
        '......kEEdSSkddEEddkSSdEEk......',
        '.....kEEdSSk.kddddk.kSSdEEk.....',
        '.....kddSSk..kggggk..kSSddk.....',
        '....kggSSk...kGGGGk...kSSggk....',
        '....kGGSk....kggggk....kSGGk....',
        '....kddSk.....kkkk.....kSddk....',
        '...kggddk..............kddggk...',
        '...kddddk..............kddddk...',
        '...kkkkkk..............kkkkkk...',
        '................................',
        '................................',
    ];

    $defs = [
        'iron_golem'     => [ 'palette' => $golem_pal,  'frame1' => $golem_f1,  'frame2' => $golem_f2 ],
        'sky_titan'      => [ 'palette' => $sky_pal,    'frame1' => $sky_f1,    'frame2' => $sky_f2 ],
        'mecha_crane'    => [ 'palette' => $mecha_pal,  'frame1' => $mecha_f1,  'frame2' => $mecha_f2 ],
        'citadel_dragon' => [ 'palette' => $dragon_pal, 'frame1' => $dragon_f1, 'frame2' => $dragon_f2 ],
    ];

    return $defs;
}

/**
 * Render a 16-bit Chrono Trigger–style Project Boss Sprite SVG (2-frame animated).
 */
function sgd_render_project_boss_svg( $boss_style = 'iron_golem', $size = 112, $extra_class = '' ) {
    $defs = sgd_get_project_boss_sprite_defs();
    $key  = isset( $defs[ $boss_style ] ) ? $boss_style : 'iron_golem';
    $def  = $defs[ $key ];

    $f1 = sgd_pixel_rows_to_rects( sgd_normalize_pixel_grid( $def['frame1'], 32 ), $def['palette'], 0, 0 );
    $f2 = sgd_pixel_rows_to_rects( sgd_normalize_pixel_grid( $def['frame2'], 32 ), $def['palette'], 0, 0 );
    $size = max( 32, (int) $size );
    $cls  = trim( 'sgd-pixel-boss-svg ' . $extra_class );

    $svg  = '<svg class="' . esc_attr( $cls ) . '" viewBox="0 0 32 32" width="' . $size . '" height="' . $size . '" shape-rendering="crispEdges" aria-hidden="true">';
    $svg .= '<g class="sgd-pixel-frame sgd-pixel-frame-1">' . $f1 . '</g>';
    $svg .= '<g class="sgd-pixel-frame sgd-pixel-frame-2">' . $f2 . '</g>';
    $svg .= '</svg>';

    return $svg;
}


// =====================================================================
// 16-BIT RTS CONSTRUCTION BUILDING GRAPHICS (STAGES 0 -> 4)
// Stage 0: Foundation & Initial Scaffolding
// Stage 1: Steel Frame & Crane Scaffolding
// Stage 2: Rising Masonry Walls & Half-Built Structure
// Stage 3: Roofing, Windows & Final Scaffolding
// Stage 4: Completed Landmark Building (100% / Boss Vanquished!)
// =====================================================================

function sgd_get_building_stage_meta( $stage = 0 ) {
    $stage = max( 0, min( 4, (int) $stage ) );
    $stages = [
        0 => [
            'stage' => 0,
            'label' => 'Tahap 1: Pondasi & Perancah Awal',
            'short' => 'Perancah Awal',
            'badge' => '🚧 Pondasi',
            'color' => '#d97706',
        ],
        1 => [
            'stage' => 1,
            'label' => 'Tahap 2: Rangka Baja & Derek',
            'short' => 'Rangka Baja',
            'badge' => '🏗️ Rangka',
            'color' => '#ea580c',
        ],
        2 => [
            'stage' => 2,
            'label' => 'Tahap 3: Dinding & Struktur Utama',
            'short' => 'Struktur Dinding',
            'badge' => '🧱 Struktur',
            'color' => '#2563eb',
        ],
        3 => [
            'stage' => 3,
            'label' => 'Tahap 4: Atap & Finishing Fasad',
            'short' => 'Finishing',
            'badge' => '🏢 Finishing',
            'color' => '#0d9488',
        ],
        4 => [
            'stage' => 4,
            'label' => 'Tahap 5: Gedung Megah Selesai!',
            'short' => 'Selesai 100%',
            'badge' => '🏛️ Selesai',
            'color' => '#16a34a',
        ],
    ];
    return $stages[ $stage ];
}

/**
 * Render an RTS-style 16-bit Construction Building SVG (32x32, 2-frame subtle animation).
 */
function sgd_render_rts_building_svg( $stage = 0, $size = 88, $extra_class = '' ) {
    $stage = max( 0, min( 4, (int) $stage ) );

    $pal = [
        'k' => '#1a1625', // outline
        'g' => '#65a30d', // grass light
        'G' => '#3f6212', // grass dark
        'd' => '#a16207', // dirt light
        'D' => '#713f12', // dirt dark
        'c' => '#cbd5e1', // concrete light
        'C' => '#94a3b8', // concrete mid
        's' => '#64748b', // concrete shadow / steel
        'w' => '#f59e0b', // wood scaffold / crane yellow
        'W' => '#b45309', // dark wood scaffold
        'o' => '#fb923c', // safety cone orange
        'r' => '#ef4444', // brick / roof red
        'R' => '#991b1b', // dark brick / roof shadow
        'b' => '#f8fafc', // building wall ivory
        'B' => '#e2e8f0', // wall shadow
        'n' => '#38bdf8', // glass window cyan
        'N' => '#0284c7', // window deep blue
        'y' => '#fde047', // golden sunlight / star
        't' => '#10b981', // SGD emerald roof/banner
        'T' => '#047857', // SGD emerald dark
        'm' => '#ffffff', // sparkle white
    ];

    if ( $stage === 0 ) {
        // STAGE 0: Dirt plot, concrete foundation slab, bamboo/wood scaffolding poles, safety cones
        $f1 = [
            '................................',
            '................................',
            '................................',
            '................................',
            '................................',
            '................................',
            '................................',
            '................................',
            '................................',
            '................................',
            '................................',
            '................................',
            '........k..............k........',
            '........w..............w........',
            '.......kWkkkkkkkkkkkkkkWk.......',
            '.......kw..............wk.......',
            '.......kW..k........k..Wk.......',
            '.......kw..w........w..wk.......',
            '......kWWkkWkkkkkkkkWkkWWk......',
            '......kww..w..cccc..w..wwk......',
            '.....kWkk..W.cCCCCc.W..kkWk.....',
            '....kWwk..kwcCCssCCcwk..kwWk....',
            '...kGkkdkkWkcCCCCCCckWkkdkkGk...',
            '..kGGddddWkkCCCCCCCCkkWddddGGk..',
            '.kGGdddDDDDccccccccccccDDDDddGk.',
            '.kGddDDoodDDDDDDDDDDDDDdooDDdGk.',
            '.kGddDDoodDDdDdDdDdDdDDdooDDdGk.',
            '..kGGDDDDDDDDDDDDDDDDDDDDDDGGk..',
            '...kkGGGGGGGGGGGGGGGGGGGGGGkk...',
            '.....kkkkkkkkkkkkkkkkkkkkkk.....',
            '................................',
            '................................',
        ];
        $f2 = $f1;
        $f2[12] = '........k......y.......k........';
        $f2[13] = '........w..............w........';
    } elseif ( $stage === 1 ) {
        // STAGE 1: Tower crane + steel girder frame + wooden scaffolding platforms
        $f1 = [
            '.......................kk.......',
            '..............kkkkkkkkkwwk......',
            '.............kwwwwwwwwwwwWk.....',
            '.............kWkkWkkWkkWkk......',
            '..............k........kW.......',
            '..............w........kw.......',
            '..............k........kW.......',
            '.......................kw.......',
            '.......k..k......k..k..kW.......',
            '.......w..s......s..w..kw.......',
            '......kWkkskkkkkkskkWk.kW.......',
            '......kwwksccccccskwwk.kw.......',
            '......kW.ks..ss..sk.Wk.kW.......',
            '......kw.ks..ss..sk.wk.kw.......',
            '.....kWWkkskkkkkkskkWWkkW.......',
            '.....kww.ksccccccsk.wwkkw.......',
            '.....kW..ks..ss..sk..WkkW.......',
            '.....kw..ks..ss..sk..wkkw.......',
            '....kWWkkskkkkkkskkkWWkkWk......',
            '....kww.kscCCCCCCcskwwkkwk......',
            '....kW..ksCCCCCCCCsk.WkkWk......',
            '...kWwk.ksCCssssCCsk.wkWWk......',
            '..kGGdkkWkcCCCCCCckWkkdGGk......',
            '.kGGdddWkkCCCCCCCCkkWdddGGk.....',
            '.kGddDDDDccccccccccDDDDddGk.....',
            '.kGddDoodDDDDDDDDDDdooDddGk.....',
            '..kGGDDDDDDDDDDDDDDDDDDGGk......',
            '...kkGGGGGGGGGGGGGGGGGGkk.......',
            '.....kkkkkkkkkkkkkkkkkk.........',
            '................................',
            '................................',
            '................................',
        ];
        $f2 = $f1;
        $f2[5] = '..............w........kw.......';
        $f2[6] = '..............s........kW.......';
        $f2[7] = '.............ksk.......kw.......';
    } elseif ( $stage === 2 ) {
        // STAGE 2: Half-built masonry walls, lower windows installed, upper scaffolding & crane
        $f1 = [
            '........................kk......',
            '...............kkkkkkkkkwwk.....',
            '..............kwwwwwwwwwwwWk....',
            '..............kWkkWkkWkkWkk.....',
            '...............k........kW......',
            '...............s........kw......',
            '......kkkkkkkkkkkkkkkk..kW......',
            '......kwwssccssccsswwk..kw......',
            '......kW.s........s.Wk..kW......',
            '.....kWWkskkkkkkkkskWWk.kw......',
            '.....kwwkbbbbbbbbbbkwwk.kW......',
            '.....kW.kbBBBBBBBBbk.Wk.kw......',
            '.....kw.kbnNbnNbnNbk.wk.kW......',
            '....kWWkkbNNbNNbNNbkkWWkkw......',
            '....kww.kbBBBBBBBBbk.wwkkW......',
            '....kW..kbbbbbbbbbbk..Wkkw......',
            '....kw..kbnNbnNbnNbk..wkkW......',
            '...kWWk.kbNNbNNbNNbk.kWWkw......',
            '...kww..kbBBBBBBBBbk..wwkWk.....',
            '...kW...kbbBBssBBbbk...WkWk.....',
            '...kw...kbBBsCCsBBbk...wkwk.....',
            '..kGGdk.kbBBsCCsBBbk.kdkGGk.....',
            '.kGGdddkkCCCCCCCCCCkkdddGGk.....',
            '.kGddDDDDccccccccccDDDDddGk.....',
            '.kGddDoodDDDDDDDDDDdooDddGk.....',
            '..kGGDDDDDDDDDDDDDDDDDDGGk......',
            '...kkGGGGGGGGGGGGGGGGGGkk.......',
            '.....kkkkkkkkkkkkkkkkkk.........',
            '................................',
            '................................',
            '................................',
            '................................',
        ];
        $f2 = $f1;
        $f2[5] = '...............s........kw......';
        $f2[6] = '......kkkkkkkkskkkkkkk..kW......';
    } elseif ( $stage === 3 ) {
        // STAGE 3: Nearly finished multi-story building with emerald roof, glass windows, tiny corner scaffold
        $f1 = [
            '.............kk.................',
            '............kttk................',
            '...........ktTTtk...............',
            '..........kttttttk..............',
            '........kkTTTTTTTTkk............',
            '.......kttttttttttttk...........',
            '......kTTTTTTTTTTTTTTk..........',
            '.....kkkkkkkkkkkkkkkkkk.........',
            '.....kbbbbbbbbbbbbbbbbk..k......',
            '.....kbBBBBBBBBBBBBBBbk..w......',
            '.....kbnNbnNbnNbnNbnNbk.kWk.....',
            '.....kbNNbNNbNNbNNbNNbk.kwk.....',
            '.....kbBBBBBBBBBBBBBBbk.kWk.....',
            '.....kbbbbbbbbbbbbbbbbk.kwk.....',
            '.....kbnNbnNbnNbnNbnNbk.kWk.....',
            '.....kbNNbNNbNNbNNbNNbk.kwk.....',
            '.....kbBBBBBBBBBBBBBBbk.kWk.....',
            '.....kbbbbbbbbbbbbbbbbk.kwk.....',
            '.....kbnNbBBssssBBbnNbk.kWk.....',
            '.....kbNNbBsCCCCsBbNNbk.kwk.....',
            '.....kbBBbBsCCCCsBbBBbk.kWk.....',
            '...kkGbbbbbsCCCCsbbbbbkWWk......',
            '..kGGgCCCCCCCCCCCCCCCCkkGk......',
            '.kGGgggccccccccccccccgggGGk.....',
            '.kGggGGgDDDDDDDDDDDDgGGggGk.....',
            '..kGGggggggggggggggggggGGk......',
            '...kkGGGGGGGGGGGGGGGGGGkk.......',
            '.....kkkkkkkkkkkkkkkkkk.........',
            '................................',
            '................................',
            '................................',
            '................................',
        ];
        $f2 = $f1;
        $f2[0] = '.............kk..y..............';
        $f2[10] = '.....kbnmbnNbnNbnNbnmbk.kWk.....';
    } else {
        // STAGE 4: 100% COMPLETED LANDMARK BUILDING! Sparkling golden crest, fluttering SGD banner, trees & plaza
        $f1 = [
            '.............k.y................',
            '.............ktttk..............',
            '.............ktTTtk.............',
            '.............k....................',
            '...........kkgyygkk.............',
            '.........kkttttttttkk...........',
            '........ktTTTTTTTTTTtk..........',
            '.......kttttyyyyyyttttk.........',
            '......kTTTTTTTTTTTTTTTTk........',
            '.....kkkkkkkkkkkkkkkkkkkk.......',
            '.....kbbbbbbbbbbbbbbbbbbk.......',
            '.....kbnmbnNbnNbnNbnNbnmk.......',
            '.....kbNNbNNbNNbNNbNNbNNk.......',
            '.....kbBBBBBBBBBBBBBBBBbk.......',
            '.....kbbbbbbbbbbbbbbbbbbk.......',
            '.....kbnNbnmbnNbnNbnmbnNk.......',
            '.....kbNNbNNbNNbNNbNNbNNk.......',
            '.....kbBBBBBBBBBBBBBBBBbk.......',
            '....kkbbbbbbbbbbbbbbbbbbkk......',
            '...kTTkbnNbBgyyyygBbNnbkTTk.....',
            '..kTttkbNNbBgnNNngBbNNbktTTk....',
            '..kTTTkbBBbBgNNNNgBbBBbkTTTk....',
            '...kWkCCCCCCCCCCCCCCCCCCkWk.....',
            '..kGGgccccccccccccccccccgGGk....',
            '.kGGgggCCCCccccccccCCCCgggGGk...',
            '.kGggggggccccccccccccggggggGk...',
            '..kGGggggggggggggggggggggGGk....',
            '...kkGGGGGGGGGGGGGGGGGGGGkk.....',
            '.....kkkkkkkkkkkkkkkkkkkk.......',
            '................................',
            '................................',
            '................................',
        ];
        $f2 = $f1;
        $f2[0] = '.............k....m.............';
        $f2[1] = '.............ktTTtk.............';
        $f2[2] = '.............ktttk..............';
        $f2[7] = '.......kttttmmyymmttttk.........';
        $f2[11] = '.....kbnNbnmbnNbnNbnmbnNk.......';
        $f2[15] = '.....kbnmbnNbnNbnNbnNbnmk.......';
    }

    $r1 = sgd_pixel_rows_to_rects( sgd_normalize_pixel_grid( $f1, 32 ), $pal, 0, 0 );
    $r2 = sgd_pixel_rows_to_rects( sgd_normalize_pixel_grid( $f2, 32 ), $pal, 0, 0 );
    $size = max( 32, (int) $size );
    $cls  = trim( 'sgd-rts-building-svg sgd-rts-stage-' . $stage . ' ' . $extra_class );

    $svg  = '<svg class="' . esc_attr( $cls ) . '" viewBox="0 0 32 32" width="' . $size . '" height="' . $size . '" shape-rendering="crispEdges" aria-hidden="true">';
    $svg .= '<g class="sgd-pixel-frame sgd-pixel-frame-1">' . $r1 . '</g>';
    $svg .= '<g class="sgd-pixel-frame sgd-pixel-frame-2">' . $r2 . '</g>';
    $svg .= '</svg>';

    return $svg;
}
