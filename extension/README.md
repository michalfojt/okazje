# Okazje: uzupełnianie (rozszerzenie Chrome)

Otwiera w kartach w tle strony pozycji bez ceny lub zdjęcia, odczytuje dane i wysyła je do `site/ext.php`.

Instalacja:
1. Rozpakuj katalog na stałe (np. `C:\Narzedzia\okazje-rozszerzenie`).
2. W Chrome: `chrome://extensions`, włącz „Tryb dewelopera”, „Załaduj rozpakowane”, wskaż katalog.
3. Kliknij ikonę rozszerzenia, wklej token (strona: Kategorie, „notatki iPhone”, „Połącz iPhone”), Zapisz, „Uruchom teraz”.

Domyślnie 4 strony co 20 minut, najwyżej 2 z jednego sklepu w przebiegu i 4 próby na pozycję.
CAPTCHA i blokad nie obchodzi. Działa tylko przy uruchomionym Chrome.
Uprawnienie „wszystkie witryny” jest potrzebne, bo linki prowadzą do różnych sklepów.

Test: `node extension/test/run.mjs` (Chromium i PHP).
