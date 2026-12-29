<?php
// Opis „gazeta”: parsowanie strony, porządkowanie odpowiedzi, pamięć. Bez internetu i bez modelu.
declare(strict_types=1);
[$site, $data] = [$argv[1], $argv[2]];
define('OKZ', 1);
require $site . '/lib.php';
require $site . '/lib33.php';
$n = 0;
function ok(bool $c, string $m): void { global $n; $n++; if (!$c) { fwrite(STDERR, "BŁĄD: $m\n"); exit(1); } }

$html = '<html><head><meta name="description" content="Mini komputer do biurka"><script type="application/ld+json">{"@type":"Product","name":"Mac Studio M4 Max","description":"36 GB RAM, 512 GB SSD"}</script></head><body><nav>Menu sklepu</nav><p>Złącza: Thunderbolt 5 &amp; HDMI</p></body></html>';
$t = desc_page_text($html);
ok(str_contains($t, '36 GB RAM') && str_contains($t, 'Mini komputer') && str_contains($t, 'Mac Studio M4 Max'), 'dane produktu ze strony');
ok(!str_contains($t, 'Menu sklepu'), 'menu pominięte');
ok(desc_page_text('') === '', 'pusta strona');
$p = desc_prompt(['title' => 'Mac Studio', 'shop' => 'X', 'price' => '9999 zł', 'notes' => ''], '');
ok(str_contains($p, 'Mac Studio') && str_contains($p, '(nie udało się pobrać)'), 'prompt bez strony');

$d = desc_clean(['co' => 'Komputer.', 'jak' => 'Stoi na biurku.', 'funkcje' => ['M4 Max', '', 5], 'zalety' => ['cichy'], 'minusy' => 'x', 'wariant' => 'null']);
ok($d !== null && $d['funkcje'] === ['M4 Max'] && $d['minusy'] === [] && $d['wariant'] === '', 'czyszczenie odpowiedzi');
ok(desc_clean(['co' => '']) === null, 'brak opisu');

ok(isset(desc_get(['title' => ''])['err']), 'brak nazwy');
ok(str_contains(desc_get(['title' => 'Mac Studio'])['err'] ?? '', 'klucza'), 'bez klucza');
jwrite('desc', [md5('mac studio') => ['co' => 'z pamięci']]);
ok((desc_get(['title' => 'Mac  Studio'])['co'] ?? '') === 'z pamięci', 'ten sam tytuł z pamięci');
echo "desc_test: OK ($n)\n";
