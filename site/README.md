# okazje - kod strony

Strona z okazjami pod https://michalfojt.pl/okazje/. Działa na hostingu seohost w PHP 8.1+, bez bazy danych. Dane są w plikach JSON w katalogu `data/`. Ten katalog jest lustrem `public_html/okazje/` na hostingu.

Partie wyników nie są pisane przez ludzi. Zadanie cykliczne „Okazje dla Michała" zapisuje je w `okazje/inbox/` w repo, a strona importuje je cronem.

## Struktura plików

Kod w tym katalogu:

- `lib.php` - wspólne funkcje: odczyt i zapis JSON (`jread()`, `jwrite()`), blokada zapisu (`locked()`), normalizacja adresów, import partii v2, konfiguracja (`cfg()`).
- `lib5.php` - archiwum pozycji gazetek i ocena atrakcyjności.
- `lib21.php` - archiwum: kontrola cen, statystyki, decyzje właściciela.
- `lib6.php` - import cyfrowych paragonów do Moich produktów.
- `lib3.php` - funkcje v3: produkty, sklepy z gazetkami, gazetki, oferty produktów, trafienia, import dodatkowych pól partii. Plik w trakcie wdrażania, jeszcze go nie ma w repo.
- `api.php` - API dla zakładek (`api.php?a=...`). Akcje v3 są w `api3.php`, dołączanym z gałęzi `default:`.
- `api3.php` - akcje v3 (`products`, `prod_save`, `shops`, `leaflet`, `leaflet_search` i pozostałe z tabeli w specyfikacji). Plik w trakcie wdrażania.
- `ingest.php` - import partii z `inbox/` (lokalnie i z GitHub). Uruchamiany z crona.
- `feed.php` - odczyt list dla zadania wyszukującego (JSON, chroniony tokenem).
- `deploy.php` - wdrażanie zmienionych plików z GitHub. Plik w trakcie wdrażania.
- `index.php` - jedna strona aplikacji, zakładki i szkielet HTML.
- `assets/app.js`, `assets/app.css` - frontend. Pliki `assets/app3.js` i `assets/app3.css` dochodzą w v3.
- `passwd.php` - zmiana hasła (tylko z linii poleceń).
- `.htaccess` - reguły Apache: blokada plików pomocniczych, nagłówki.

Katalogi, których nie ma w repo, istnieją tylko na serwerze:

- `data/` - pliki danych JSON (oferty, produkty, gazetki, trafienia, sklepy). W `data/backup/` są kopie zapasowe z wdrożeń.
- `img/` - zdjęcia ofert, okładki gazetek i zdjęcia produktów.
- `inbox/` - partie wyników od zadania cyklicznego.
- `config.php` - konfiguracja i hasło. Nigdy nie trafia do repo.

## Ceny w walutach (fx.php)

- Cena w EUR, USD, GBP, CHF, CZK, SEK, NOK, DKK, HUF lub CNY jest przy zapisie przeliczana po średnim kursie NBP (tabela A, ostatnia opublikowana w chwili dodania) i zapisywana jako „855,70 zł (199 €)”. Kurs nie jest później zmieniany.
- Dotyczy ofert, ofert produktów, gazetek, trafień i „notatek iPhone”. Ceny zapisane wcześniej przelicza jednorazowo cron (`data/fx_backfill.json`), po kursie z chwili przeliczenia.
- Gdy NBP nie odpowiada i nie ma kursu z ostatnich 7 dni, cena zostaje w oryginale.

## Menu

Dwie główne funkcje to Okazje i Gazetki, reszta jest dodatkiem.

- Okazje (`#/oferty`): Nowe (ostatnia doba), 14 dni (`?dni`), W dobrej cenie (`?wraca`), Wybrane (`#/wybrane`).
- Gazetki: Dla mnie (`#/dzis`), Wszystkie promocje (`#/gazetki`), Połączone (`?polaczone`), ukryte produkty (`?ukryte`).
- Lista zakupów (`#/lista`).
- Śledzone: Moje produkty (`#/produkty`), Z iPhone'a (`#/notatki`), Chcę to mieć (`#/rzeczy?chce`).
- Więcej: dodatki (YouTube, Moje rzeczy, Archiwum cen), ustawienia okazji, ustawienia gazetek, konto.

## Format partii

Plik partii nazywa się `RRRR-MM-DD-GGMM.json` i leży w `inbox/`. Pola `run`, `offers` i `images` są bez zmian. Pola v3 (`searched_products`, `product_offers`, `leaflets`, `leaflet_hits`) są opcjonalne.

Pełny opis pól i reguły importu są w `docs/v3-spec.md`. Przykład z danymi zmyślonymi jest w `docs/przyklad-partii-v3.json`.

## Atrakcyjność 1-10 i archiwum (lib5.php)

- Każda pozycja gazetki trafia na stałe do `data/arch-RRRR-MM.json` (miesiąc początku promocji). Zapis przy imporcie, w cronie (`arch_sync()`) i przed usunięciem starej gazetki.
- Punkty za realny rabat po spełnieniu warunku: poniżej 10% = 2, od 10 = 3, 20 = 4, 25 = 5, 33 = 6, 40 = 7, 45 = 8, 55 = 9, 65 = 10. „Do -X%” liczone jako 60% X. Karta i zakup kilku sztuk nie obniżają oceny.
- Historia: promocje z 365 dni zakończone przed początkiem bieżącej, jedna na sklep i datę. Porównanie ceny za kg, l, szt lub opakowanie z medianą (marka i kategoria: głębokość rabatu). Waga 30% przy 1 obserwacji, 50% przy 2, 70% od 3; inna gramatura: połowa wagi.
- Turbo okazja: ta sama gramatura, co najmniej 3 obserwacje z 28 dni, cena nie wyższa od minimum i co najmniej 15% poniżej mediany. Pozorna okazja: rabat od 25%, ale cena nie niższa od mediany (min. 2 obserwacje), ocena najwyżej 5.
- Brak rabatu i historii: 3 z oznaczeniem niepewności.
- „To inny produkt” zapisuje rozłączoną parę w `data/arch_split.json` (API `hist_split`).
- Pozycje gazetek w partii mogą mieć opcjonalne pola `brand`, `size`, `unit_price`.

## Archiwum: wiarygodność cen i statystyki (lib21.php, assets/arch.js)

- Surowe `arch-*.json` nie jest zmieniane. Przy odczycie każdy zapis dostaje stan: `ok`, `est` (cena poprawiona automatycznie) albo `bad` (pominięta), z powodem.
- Kontrola (`ar_observe()`, `ar_check()`): cena groszowa z kuponu, kwota kaucji, gramatura w polu ceny, zgubiony przecinek („799”), cena jednej sztuki przy wielopaku, cena ponad 2,5 raza inna niż w innych promocjach tego produktu (`AR_FAR`) albo ponad 5 razy inna niż u podobnych produktów (`AR_FAR_KIND`, tylko odczyty bez „zł” lub poniżej 1 zł). Poprawka jest przyjmowana tylko wtedy, gdy trafia w cenę odniesienia.
- Produkt to te same słowa i to samo opakowanie: 4×1 l i 2×2 l są osobno, a łączy je `fam` (porównanie za kg, l, szt.).
- Statystyki liczone są z promocji (`ar_terms()`): ta sama cena w tym samym sklepie w stykających się terminach to jedna promocja. „Zwykle” to mediana pozostałych promocji, bez bieżącej (`ar_stats()`).
- Promocje na marki i kategorie (rabat w %) mają osobny widok (`archive&src=brands`).
- Decyzje właściciela: API `arch_fix` (ok, set, drop, reset), `data/arch_fix.json`. Zostają przy zapisie po zmianie nazwy pozycji.
- `data/arch_quality.json` (cron i każda decyzja): ocena 1-10 pomija błędne zapisy i bierze ceny po poprawce.
- Test: `tests/arch_test.php`.

## Import paragonów (lib6.php, ocr.php)

- „Wgraj paragony” w Moich produktach przyjmuje pliki JSON z aplikacji Biedronki (do 30 naraz). Przeglądarka wysyła tylko pozycje sprzedaży i stopkę fiskalną. Plik paragonu nie jest zapisywany.
- Przyjmuje też zdjęcia paragonów z aplikacji Lidla (PNG, JPG, WebP). Tekst odczytuje w przeglądarce Tesseract (OCR); na serwer trafia tylko tekst od początku paragonu do jego numeru, obrazek nie jest wysyłany.
- Pliki OCR podaje `ocr.php` (tylko po zalogowaniu): przy pierwszym użyciu hosting pobiera je z cdn.jsdelivr.net (zapas: unpkg.com) w wersjach 7.0.0 i 1.0.0, sprawdza sha256 i trzyma w `data/ocr/`. Zmiana wersji wymaga nowych sum w `ocr.php`.
- Zakupy jednorazowe (narzędzia, elektronarzędzia, akumulatory, sprzęt ogrodowy) są pomijane w obu sklepach i wypisane w wyniku importu. Lista słów: `RECEIPT_ONEOFF` w `lib6.php`; w Lidlu także pozycje z numerem artykułu w nazwie (6 cyfr i więcej).
- Odczyt ze zdjęcia może mylić znaki, zwłaszcza przy małych obrazkach. Różnica jednej litery nie tworzy duplikatu; przy zdjęciu węższym niż 600 px łączone są też nazwy różniące się tylko liczbami.
- Produkt ma `source: receipt` i pole `receipt` (klucze nazw z paragonu, liczba zakupów, ostatnia data i cena). Ten sam paragon wgrany drugi raz niczego nie zmienia. Torby, kaucje i storna są pomijane.
- Usunięty produkt trafia na listę `data/receipt_ignored.json` i nie wraca przy kolejnym imporcie, chyba że użytkownik kliknie „Przywróć usunięte”.
- Dopasowanie do gazetek: pusta marka oznacza „bez marki”, a fraza ze słów kluczowych porównywana jest z nazwą pozycji (jedno słowo musi ją zaczynać).
- Rozwijanie skrótów, rozpoznawanie marek i słowa kluczowe to listy w `lib6.php`.
- Nie wrzucaj prawdziwych paragonów do repo (test `receipt_test.php` ma dane zmyślone).

## „+” na liście gazetek (lib3.php `product_from_promo`, akcja `prod_from_promo`)
Przycisk „+” przy pozycji promocji dodaje ją do „Moich produktów” (nazwa pozycji, marka z gazetki). Pozycja „cała marka” daje produkt o nazwie marki, „kategoria” produkt ze słowem kluczowym. Ta sama nazwa nie jest dodawana drugi raz. Usuwanie: przycisk „Usuń” przy produkcie w Moje produkty (`prod_delete`, kasuje też jego oferty i trafienia).

## „Nie interesuje mnie” (lib3.php, data/skip.json)

- Przycisk z przekreślonym okiem przy pozycji (i przy grupie) na liście „Promocje w gazetkach” oznacza produkt flagą (API `promo_skip`, wspólne dla kont z edycją; gość nie widzi przycisku). Klucz to `skip_key()`: nazwa po `slug()` bez sufiksu „(wariant N)”, więc flaga działa też w kolejnych gazetkach. JS ma tę samą funkcję (`skipKey` w app3.js).
- Oznaczone pozycje znikają z listy; przełącznik „Pokaż produkty, które mnie nie interesują” dokłada je na koniec listy z przyciskiem „Przywróć”. Domyślnie wyłączony.
- „Wgraj PDF”: po odczycie gaz.php `skipmask` sprawdza nazwy i oznaczone pozycje są w tabeli importu odznaczone (można je zaznaczyć z powrotem).
- Limit pozycji na gazetkę: `LEAFLET_ITEMS_MAX` = 800.

## Zgoda na płatny model (lib9.php, assets/paid.js, data/paid_consent.json)

- Panel „Płatny model AI” (Gazetki, Kategorie, lista notatek iPhone): pole „Włącz płatny model”, lista modeli z cennikiem, „Zgoda na 1 h / 2 h / 6 h” i „Zatwierdź”. Zgoda jest jedna dla całej strony, tylko dla właściciela (API `paid_state`, `paid_models`, `paid_set`, `paid_off`).
- Dopóki zgoda trwa, `paid_consent()` zwraca model, a funkcje AI w tle pytają go jako pierwszy, darmowe zostają zapasem: `or_plan()` (nazwy, duplikaty, opisy produktów), `group_ask()` (łączenie produktów), `imgai_choose()` (zdjęcia AI), `rep_ask()` (raporty). Wgrywanie PDF ma własny przycisk płatnego modelu i zgody nie używa.
- Koszt każdego płatnego zapytania (usage.cost z odpowiedzi OpenRoutera) dopisuje `gaz_post()` do data/or_spend.log; panel pokazuje sumę od początku zgody.

## YouTube (lib29.php, lib30.php, assets/yt.js)

Zakładka „YouTube” (tylko właściciel; na telefonie w „Więcej”). Dane w `data/youtube.json`, koszty w `data/yt_spend.log`.

- Źródła: kanały (lista przesłanych, co 6 h), frazy i frazy z profilu (`search.list`, co 12-72 h, najwyżej 90 wyszukiwań na dobę), ręcznie wklejone linki. Wymaga klucza YouTube Data API v3 (`data/youtube_key.json`); bez niego działa tylko ręczne dodawanie.
- Sito (wiek, długość, transmisje, słowa wykluczone), potem ocena tytułu i opisu 0-10 darmowym modelem (gdy darmowe nie odpowiadają: płatnym, w budżecie).
- Analiza filmu: płatny model Gemini przez OpenRouter, dostawca `google-ai-studio` (tylko on przyjmuje linki YouTube). Gdy odpowiedź nie pokazuje zużycia tokenów wideo, wynik jest odrzucany.
- Budżet miesięczny YouTube jest osobny i nie zależy od przycisku „AI”. Wszystkie płatne zapytania idą przez `yt_paid()`.
- Linki: z opisu filmu, potem wyszukiwarka (`openrouter:web_search`, adresy tylko z cytowań), potem strona producenta. Strona musi pasować do modelu produktu. Cena ze sklepu, który blokuje serwer, ma oznaczenie „niepotwierdzona”.
- Automat jest domyślnie wyłączony („Ustawienia”). Cron (`ingest.php`) analizuje kilka filmów na przebieg.
- Tytuły i opisy z API są po 29 dniach odświeżane albo usuwane (`yt_refresh()`).
- Test na atrapach: `tests/yt_test.php`.

## Cron

Import działa co 15 minut:

```
*/15 * * * * php .../public_html/okazje/ingest.php >> ~/okazje-ingest.log 2>&1
```

Przełączniki `ingest.php`: `--local` (tylko `inbox/`), `--prune` (tylko czyszczenie), `--images` (tylko szukanie brakujących zdjęć). Log jest w `~/okazje-ingest.log`.

## feed.php

Adres: `feed.php?token=...`. Token jest w `config.php` jako `feed_token`. Bez poprawnego tokenu odpowiedź to 403. Odpowiedź zawiera klucze:

- `categories` - kategorie z opisami dla wyszukiwania.
- `extra_sources` - aktywne strony do przeszukiwania.
- `missing_images` - oferty bez zdjęcia.
- v3: `products`, `leaflet_shops`, `leaflets_known`, `known_hits`. Szczegóły w specyfikacji, sekcja 3.

## Wdrażanie (v3)

1. Zaloguj się do panelu strony.
2. Otwórz https://michalfojt.pl/okazje/deploy.php.
3. Sprawdź listę plików. Statusy: zgodny, inny, brak na serwerze. Porównanie idzie po sha256 z `site/MANIFEST.json` w repo.
4. Kliknij „Wdróż zmienione".

Manifest ma w `files` najwyżej 60 plików, reszta jest w `extra`. Starsza wersja `deploy.php` widzi tylko `files`: po pierwszym „Wdróż zmienione” trzeba odświeżyć stronę i kliknąć drugi raz.

Przed nadpisaniem każdy zmieniony plik trafia do `data/backup/<RRRRmmdd-HHMMSS>/`. Deploy nie rusza `config.php`, katalogów `data/`, `img/`, `inbox/` ani plików spoza manifestu.

## Konta dodatkowe

`users.php` (tylko właściciel, czyli konto z `config.php`): dodanie, zmiana hasła i usunięcie konta. Hashe są w `data/users.json`. Konto dodatkowe nie ma zakładek Oferty i Wybrane (także w API) ani dostępu do `users.php`, `deploy.php` i `snapshot.php`. Moje produkty, Gazetki i Kategorie są wspólne.

## Notatki iPhone (lib7.php, add.php)

- Skrót na iPhonie wysyła POST na `add.php` z polami `token` i `text` (link albo cała notatka). Lista (dodawanie, usuwanie), token i adres są w Kategorie → „notatki iPhone” (`#/kategorie?notatki`). W Ofertach widok „notatki iPhone” pokazuje tylko oferty z tej kategorii, a w pozostałych widokach są one na górze.
- Linia notatki `Nazwa | cena | sklep | link` daje nazwę, cenę i sklep, nagłówek `== Dział ==` dział; ponowne wysłanie uzupełnia opisy. Widok „notatki iPhone” w Ofertach pokazuje karty tych produktów; zdjęcia dociąga cron (`ingest.php`).
- Każda pozycja ma kategorię strony zgadywaną po nazwie (`notes_guess_category`), do zmiany w Kategorie → „notatki iPhone”. Listę można filtrować po kategorii i sortować po nazwie (domyślnie), dacie dodania i cenie z notatki.
- Dane: `data/notes.json`. Usunięta pozycja nie wraca przy wysłaniu całej notatki, przywraca ją wysłanie samego linku.
- Feed: kategoria `notatki-iphone` dostaje w polu `how` 6 produktów na uruchomienie (nowe z ostatnich 12 h, potem po kolei). Zadanie traktuje ją jak kategorię dodaną przez użytkownika.
- Gość i konta dodatkowe nie widzą tej kategorii ani jej linków.

## Zmiana hasła

Na hostingu, w katalogu `okazje`:

```
php passwd.php 'nowe-haslo'
```

Skrypt wypisuje hash. Wklej go do `config.php` jako `pass_hash`. Hasło musi mieć co najmniej 10 znaków. Skrypt nie działa z przeglądarki.

## Bezpieczeństwo

- `config.php` nigdy nie idzie do repo. Zawiera hasło, hash i token.
- Repo jest publiczne, bo strona też jest publiczna. Nie wrzucaj tu haseł, tokenów, adresów domowych ani danych logowania. Przykłady w `docs/` mają dane zmyślone.
- Dane z partii są niezaufane. Kod przycina długości, sprawdza adresy `http(s)` i nie przepuszcza HTML. Teksty w UI idą przez `textContent`.
- `.htaccess` blokuje `config`, `lib`, `lib3`, `api3`, `ingest` i `passwd` oraz pliki `.json`, `.md`, `.sh`, `.log` i `.tmp`.
- CSP strony to `default-src 'self'`. Zewnętrzne zasoby nie są ładowane.

## Wgraj PDF (gazetki przez OpenRouter)

Zakładka Gazetki, przycisk „Wgraj PDF” (tylko właściciel). Przeglądarka zamienia strony na obrazy (pdf.js), `gaz.php` wysyła po jednej stronie do modelu, wynik po sprawdzeniu w podglądzie trafia do tego samego importu co partie zadania.

- Klucz API wpisuje się na stronie („Ustawienia OpenRouter”); leży w `data/openrouter.json` i nie wraca do przeglądarki.
- Domyślnie tylko darmowe modele z obsługą obrazów (lista z API, co 6 h). Płatny działa dopiero po wpisaniu w ustawieniach i wybraniu z listy.
- Limit darmowych: 20 zapytań/min i dzienny. Odczytane strony są pamiętane w przeglądarce, więc ten sam plik można dokończyć później.
- `pdfjs.php` pobiera bibliotekę w ustalonej wersji, sprawdza sha256 i trzyma w `data/pdfjs/`.
- Kod: `lib9.php`, `gaz.php`, `pdfjs.php`, `assets/gaz.js`, `assets/gaz.css`. Test: `tests/gaz_test.php`.

## Rozszerzenie Chrome (ext.php i katalog extension/)

Sklepy bywają zablokowane dla serwera hostingu, więc braki uzupełnia przeglądarka użytkownika.
`ext.php` (POST, token jak dla iPhone'a) oddaje pozycje bez zdjęcia lub ceny i przyjmuje wynik; stan prób w `data/ext.json`.
Instalacja rozszerzenia: `extension/README.md`. Test: `node extension/test/run.mjs`.

## Todoist (lista zakupów)

Więcej, „Integracje” (właściciel i konta dodatkowe, każde osobno). Użytkownik wkleja osobisty token API i wybiera projekt albo sekcję.

- Token, wybrana lista i kolejka usunięć: `data/todoist.json` (prawa 0600). Token nie wraca do przeglądarki.
- Synchronizacja w obie strony (`td_sync()` w `lib20.php`): po zmianie na liście, po jej otwarciu i z crona co 15 min. API Todoist v1: odczyt `/tasks`, zapis poleceniami `/sync`.
- Pozycja usunięta na stronie: zadanie utworzone przez stronę jest kasowane, zadanie wpisane w Todoist odhaczane.
- Błąd API, brak listy albo niepełna odpowiedź nie usuwają pozycji ze strony.
- Test: `tests/todoist_test.php` z atrapą `todoist_mock.php`.
- Opis zadania powstaje z aktualnych promocji (`list_desc()`); opisu zmienionego ręcznie w Todoist program nie nadpisuje.
- Zadania ze strony tworzą blok ułożony wg sklepu i grupy towarowej (`td_order()`, pole `order_key`, zapasowo `item_reorder`).

## Lista zakupów: promocje i grupy (lib22.php)

`list_refresh()` (cron, otwarcie listy, synchronizacja) wylicza dla pozycji dodanych z gazetek trwające promocje w sklepie dodania i w innych. Ten sam produkt to „połączony produkt” z Gazetek albo ta sama nazwa i gramatura. Po końcu promocji zostaje nazwa sklepu.
Grupa towarowa: `kategoria` z opisu modelu (`data/groups-class.json`), a gdy jej nie ma, reguły `LIST_CAT_RULES`. Test: `tests/listpromo_test.php`.

## Przepisy na liście zakupów (lib25.php)

- Skrót „Przepis do zakupów” wysyła POST na `add.php` (`token` jak w „Do okazji”, `mode=recipe`, `text`: link albo zaznaczona lista składników). Grupa trafia na listę właściciela.
- Składniki: JSON-LD `Recipe`, potem mikrodane, na końcu model wskazuje linie w tekście strony (przyjmowane tylko dosłowne).
- Model (OpenRouter, te same ustawienia co przy nazwach) porządkuje nazwy i ilości; liczba spoza linii przepisu jest zastępowana odczytem z reguł. Bez klucza działają same reguły. Sumowanie w kodzie, różne jednostki zostają osobno („250 g + 2 łyżki”).
- Ponowne wysłanie tego samego adresu zastępuje grupę.
- Todoist: zadanie z nazwą przepisu i podzadania; puste zadanie przepisu jest zamykane.
- Przeliczanie: skrót najpierw wysyła `mode=recipe_info` (pytanie z porcjami i blachą ze strony, bez modelu), potem `mode=recipe` z polem `scale` = `x|2|`, `porcje|chcę|oryginał` albo `blacha|chcę|oryginał` (0 = z przepisu). Blacha według powierzchni, sztuki w górę.
- Miary kuchenne (szklanka 250 ml, łyżka, łyżeczka, szczypta, kostka) są zawsze przeliczane na g, płyny na ml: tabela `RC_WEIGHTS` w lib25.php.
- Test: `tests/recipe_test.php`.

Produkty z paragonów bez wskazanych sklepów nie są szukane w internecie: hosting porównuje je tylko z zapisanymi gazetkami (`product_leaflet_only()`).

## Opis „gazeta” na kartach ofert

Ikonka gazety obok nazwy sklepu (tylko właściciel) pokazuje opis techniczny: co to, która wersja, jak działa, parametry, zalety, na co uważać. `lib33.php` czyta stronę oferty i pyta model przez OpenRouter (darmowy, płatny tylko w trybie płatnym). Wynik zostaje w `data/desc.json` (do 500, klucz z tytułu). Test: `tests/desc_test.php`.
