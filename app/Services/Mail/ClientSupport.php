<?php

namespace App\Services\Mail;

/**
 * Which email apps will break this design? Looks for HTML and CSS features that some apps don't
 * support. The table is a summary of public email-client support data (caniemail.com); it is a
 * guide, not a guarantee, so test important emails in the real apps too.
 */
class ClientSupport
{
    public const CLIENTS = [
        'apple' => 'Apple Mail',
        'gmail' => 'Gmail',
        'outlook' => 'Outlook (Windows)',
        'outlookcom' => 'Outlook.com',
        'yahoo' => 'Yahoo Mail',
    ];

    /**
     * name, how to spot it, support per app (y = yes, p = partly, n = no), what to do instead.
     * Order of support: apple, gmail, outlook, outlookcom, yahoo.
     * Names in LAYOUT break the design when unsupported; the rest only lose decoration.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private const FEATURES = [
        ['Flexbox (display: flex)', '/display\s*:\s*(inline-)?flex/', 'ypnpp', 'Use tables for side-by-side layout; Outlook ignores flex completely.'],
        ['CSS grid', '/display\s*:\s*(inline-)?grid/', 'ynnnn', 'Use tables. Only Apple Mail supports grid.'],
        ['position: absolute / fixed', '/position\s*:\s*(absolute|fixed)/', 'ynnnn', 'Remove it. Layout with tables and padding instead.'],
        ['Web fonts (@font-face)', '/@font-face|fonts\.googleapis\.com/', 'ynnnn', 'Fine as a bonus, but set a safe fallback like Arial or Georgia; most apps will use it.'],
        ['CSS variables (var(--x))', '/var\(--/', 'ynnnn', 'Write the real colour and size values instead.'],
        ['Background images in CSS', '/background(-image)?\s*:[^;]*url\(/', 'yyyyy', ''],
        ['Rounded corners (border-radius)', '/border-radius/', 'yynyy', 'Outlook (Windows) shows square corners. Make sure it still looks fine square.'],
        ['Shadows (box-shadow)', '/box-shadow/', 'ynnpp', 'Don\'t rely on shadows to separate content; use borders or background colour.'],
        ['Gradients (linear-gradient)', '/linear-gradient|radial-gradient/', 'ypnyy', 'Set a solid background-color first as a fallback.'],
        ['Media queries (@media)', '/@media/', 'ypnpp', 'Build mobile-first so it still works when @media is ignored.'],
        ['Dark-mode styles (prefers-color-scheme)', '/prefers-color-scheme/', 'ynnnn', 'Only Apple Mail honours it. Check the dark-mode preview: other apps invert colours themselves.'],
        ['max-width', '/max-width/', 'yynyy', 'Outlook (Windows) ignores max-width; wrap content in a fixed-width table.'],
        [':hover effects', '/:hover/', 'ypnyy', 'Fine as an extra, never needed to read or click.'],
        ['object-fit on images', '/object-fit/', 'ynnnn', 'Crop the image to the right size before sending.'],
        ['WebP images', '/\.webp(\?|"|\'|\s|\))/', 'yynyy', 'Use JPG or PNG for Outlook (Windows).'],
    ];

    private const LAYOUT = [
        'Flexbox (display: flex)', 'CSS grid', 'position: absolute / fixed', 'CSS variables (var(--x))', 'max-width',
        'WebP images', 'SVG images', 'Video (<video>)', 'Forms (<form>)', 'JavaScript (<script>)',
    ];

    /** Tags matched against the HTML itself. */
    private const TAGS = [
        ['SVG images', 'svg', 'ynnnn', 'Use PNG. Gmail and Outlook don\'t show SVG.'],
        ['Video (<video>)', 'video', 'ynnnn', 'Use a thumbnail image that links to the video.'],
        ['Forms (<form>)', 'form', 'ynnnp', 'Link to a form on your website instead.'],
        ['JavaScript (<script>)', 'script', 'nnnnn', 'No email app runs JavaScript. Remove it.'],
    ];

    /** @return array{clients: array<string, string>, features: list<array<string, mixed>>, works: array<string, string>, clipped: bool, html_kb: float} */
    public function analyze(HtmlDoc $doc): array
    {
        $found = [];
        foreach (self::FEATURES as [$name, $pattern, $support, $fix]) {
            if (preg_match($pattern, $doc->css) || ($name === 'WebP images' && preg_match($pattern, strtolower($doc->html)))) {
                $found[] = $this->row($name, $support, $fix);
            }
        }
        foreach (self::TAGS as [$name, $tag, $support, $fix]) {
            if ($doc->has($tag)) {
                $found[] = $this->row($name, $support, $fix);
            }
        }

        // Per app: "breaks" if a layout feature is missing, "check" if something is partial or only
        // decoration is lost (no rounded corners, no shadow), otherwise "good".
        $works = [];
        foreach (array_keys(self::CLIENTS) as $c) {
            $works[$c] = 'good';
            foreach ($found as $f) {
                $level = $f['support'][$c];
                if ($level === 'n' && $f['layout']) {
                    $works[$c] = 'breaks';
                    break;
                }
                if ($level !== 'y') {
                    $works[$c] = 'check';
                }
            }
        }

        // Gmail cuts off messages over about 102 KB of HTML and hides the rest behind "View entire message".
        $kb = round(strlen($doc->html) / 1024, 1);

        return ['clients' => self::CLIENTS, 'features' => $found, 'works' => $works, 'clipped' => $kb > 102, 'html_kb' => $kb];
    }

    /** @return array{name: string, support: array<string, string>, fix: string, layout: bool} */
    private function row(string $name, string $support, string $fix): array
    {
        return [
            'name' => $name,
            'support' => array_combine(array_keys(self::CLIENTS), str_split($support)),
            'fix' => $fix,
            'layout' => in_array($name, self::LAYOUT, true),
        ];
    }
}
