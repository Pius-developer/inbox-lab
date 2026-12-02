<?php

namespace App\Services\Mail;

/**
 * A realistic order email with a few deliberate mistakes, so a new inbox has something to show:
 * a link to localhost, an image that doesn't exist, missing alt text, flexbox and a web font.
 */
class SampleEmail
{
    /** @return array<string, mixed> */
    public static function fields(string $to): array
    {
        $html = <<<'HTML'
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600&display=swap" rel="stylesheet">
<style>
  body { margin:0; background:#f4efe8; font-family: Georgia, serif; color:#2b211a; }
  .wrap { max-width:560px; margin:0 auto; padding:32px 20px; }
  .card { background:#ffffff; border-radius:14px; padding:28px; box-shadow:0 2px 10px rgba(0,0,0,.06); }
  h1 { font-family:'Fraunces', Georgia, serif; font-size:26px; margin:0 0 8px; }
  .row { display:flex; justify-content:space-between; padding:10px 0; border-bottom:1px solid #eee3d6; }
  .btn { display:inline-block; background:#b5532d; color:#fff !important; text-decoration:none; padding:12px 22px; border-radius:999px; font-weight:bold; }
  .muted { color:#8a7b6d; font-size:13px; }
  @media (max-width:480px) { .card { padding:20px; } h1 { font-size:22px; } }
</style></head>
<body><div class="wrap">
  <p style="text-align:center;margin:0 0 20px"><img src="cid:logo@kettleandcrumb" width="120" alt="Kettle &amp; Crumb"></p>
  <div class="card">
    <h1>Your coffee is on its way</h1>
    <p>Hi Amara, order <b>#1042</b> left our roastery this morning and should reach you in 2–3 working days.</p>
    <div class="row"><span>Ethiopia Guji, 250 g</span><span>€14.00</span></div>
    <div class="row"><span>Brazil Cerrado, 250 g</span><span>€12.50</span></div>
    <div class="row"><span>Delivery</span><span>€4.90</span></div>
    <div class="row" style="border:0"><b>Total</b><b>€31.40</b></div>
    <p style="text-align:center;margin:26px 0 8px"><a class="btn" href="http://localhost:8000/orders/1042/track">Track your parcel</a></p>
    <p style="margin-top:26px"><img src="http://example.com/img/brew-guide-banner.jpg" style="width:100%;border-radius:10px"></p>
    <p>New to Guji? Read our <a href="https://example.com/">brewing guide</a> for the recipe we use every morning.</p>
  </div>
  <p class="muted" style="text-align:center">Kettle &amp; Crumb Roasters · 12 Rue des Tanneurs, Lyon<br>Questions? Just reply to this email.</p>
</div></body></html>
HTML;

        $text = "Your coffee is on its way\n\nHi Amara, order #1042 left our roastery this morning and should reach you in 2-3 working days.\n\n"
            ."Ethiopia Guji, 250 g   EUR 14.00\nBrazil Cerrado, 250 g  EUR 12.50\nDelivery               EUR 4.90\nTotal                  EUR 31.40\n\n"
            ."Track your parcel: http://localhost:8000/orders/1042/track\n\nKettle & Crumb Roasters, 12 Rue des Tanneurs, Lyon";

        return [
            'from' => ['email' => 'orders@kettleandcrumb.example', 'name' => 'Kettle & Crumb'],
            'to' => [['email' => $to, 'name' => 'Amara Okafor']],
            'subject' => 'Order #1042 has shipped',
            'html' => $html,
            'text' => $text,
            'attachments' => [[
                'content_id' => 'logo@kettleandcrumb',
                'filename' => 'logo.png',
                'content_type' => 'image/png',
                'content' => base64_encode(self::logo()),
            ]],
        ];
    }

    /** A small terracotta badge, drawn here so the sample needs no files. */
    private static function logo(): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            // 1×1 terracotta pixel.
            return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGO4ahYHAAKyAUuuJ38xAAAAAElFTkSuQmCC');
        }
        $im = imagecreatetruecolor(240, 64);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        $c = imagecolorallocate($im, 181, 83, 45);
        imagefilledellipse($im, 32, 32, 56, 56, imagecolorallocate($im, 43, 33, 26));
        imagefilledellipse($im, 32, 32, 30, 30, $c);
        imagestring($im, 5, 72, 16, 'KETTLE & CRUMB', $c);
        imagestring($im, 3, 72, 36, 'coffee roasters', imagecolorallocate($im, 138, 123, 109));
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }
}
