# Okazje: uzupełnianie (rozszerzenie Chrome)

Otwiera w kartach w tle strony pozycji bez ceny lub zdjęcia, odczytuje dane i wysyła je do `site/ext.php`.

Instalacja:
1. Rozpakuj katalog na stałe (np. `C:\Narzedzia\okazje-rozszerzenie`).
2. W Chrome: `chrome://extensions`, włącz „Tryb dewelopera”, „Załaduj rozpakowane”, wskaż katalog.
3. Kliknij ikonę rozszerzenia, wklej token (strona: Kategorie, „notatki iPhone”, „Połącz iPhone”), Zapisz, „Uruchom teraz”.

Od wersji 1.1.0: gdy strona oferty nie daje zdjęcia (albo sklep ją blokuje), rozszerzenie szuka go w Bing Images w karcie w tle, pobiera do 5 obrazów w przeglądarce i wysyła je na serwer; wybiera ten sam darmowy model co przy wyszukiwaniu z serwera (próg 80%). Pozycje tylko bez zdjęcia mają stronę czytaną raz, potem do 6 prób co 6 h z innym hasłem.

Domyślnie 4 strony co 20 minut, najwyżej 2 z jednego sklepu w przebiegu i 4 próby na pozycję.
CAPTCHA i blokad nie obchodzi (także Bing: po blokadzie do końca przebiegu nie szuka). Działa tylko przy uruchomionym Chrome.
Uprawnienie „wszystkie witryny” jest potrzebne, bo linki prowadzą do różnych sklepów.

Test: `node extension/test/run.mjs` (Chromium i PHP).

Aktualizacja z wcześniejszej wersji: podmień pliki w katalogu i w `chrome://extensions` kliknij odświeżenie przy rozszerzeniu. Token i ustawienia zostają.
