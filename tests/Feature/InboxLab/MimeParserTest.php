<?php

use App\Services\Mail\MimeParser;

it('reads a multipart email with encoded headers, quoted-printable text and an attachment', function () {
    $raw = <<<'EML'
From: =?UTF-8?B?QW3DoXJh?= <amara@example.com>
To: "Doe, Jane" <JANE@example.com>, bob@example.com
Subject: =?UTF-8?Q?Caf=C3=A9_menu?= is
 ready
Message-ID: <abc@example.com>
MIME-Version: 1.0
Content-Type: multipart/mixed; boundary="mix"

--mix
Content-Type: multipart/alternative; boundary=alt

--alt
Content-Type: text/plain; charset=utf-8
Content-Transfer-Encoding: quoted-printable

Caf=C3=A9 opens at 8=
am.
--alt
Content-Type: text/html; charset=ISO-8859-1
Content-Transfer-Encoding: quoted-printable

<p>Caf=E9</p>
--alt--
--mix
Content-Type: application/pdf; name="menu.pdf"
Content-Disposition: attachment; filename*=utf-8''men%C3%BA.pdf
Content-Transfer-Encoding: base64

JVBERi0xLjQ=
--mix--
EML;

    $p = (new MimeParser)->parse($raw);

    expect($p['headers']['Subject'])->toBe('Café menu is ready')
        ->and($p['headers']['From'])->toBe('Amára <amara@example.com>')
        ->and($p['text'])->toBe('Café opens at 8am.')
        ->and($p['html'])->toBe('<p>Café</p>')
        ->and($p['attachments'])->toHaveCount(1)
        ->and($p['attachments'][0]['filename'])->toBe('menú.pdf')
        ->and($p['attachments'][0]['content'])->toBe('%PDF-1.4');

    expect(MimeParser::addresses($p['headers']['To']))->toBe([
        ['email' => 'jane@example.com', 'name' => 'Doe, Jane'],
        ['email' => 'bob@example.com', 'name' => null],
    ]);
});

it('reads a plain email with no MIME parts', function () {
    $p = (new MimeParser)->parse("From: a@b.com\r\nSubject: Hi\r\n\r\nJust text.\r\n");
    expect($p['text'])->toBe('Just text.')->and($p['html'])->toBeNull();
});
