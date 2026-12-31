# UGO

**UGO** è un progetto sperimentale di **Intelligenza Artificiale simbolica** sviluppato in PHP, pensato come entità conversazionale con memoria temporale persistente, ragionamento non-monotono e architettura modulare predisposta alla multisensorialità.

> *Nato ufficialmente il 31 dicembre 2026 alle 23:40.*

## Architettura

Il progetto è strutturato in PHP 8.3 (PSR-4 sotto `Merlitti\Ugo\`):

- **`src/NLP/`** — Layer di analisi linguistica disaccoppiato tramite `LinguisticAnalyzerInterface`.
  - Attualmente implementato con `TintLinguisticAnalyzer` (estrazione di lemmi, POS, NER, tratti morfologici DigiMorph con tempi verbali/persone e dipendenze sintattiche).
- **`src/Memory/`** — Base di conoscenza persistente su **SQLite** (`SqliteKnowledgeBase`) ispirata a un **Event Calculus leggero**:
  - Storia immutabile e bitemporale degli eventi (`happened_at` vs `recorded_at`).
  - **Clipping non-monotono** (anche retroattivo) basato su predicati funzionali e incompatibilità.
  - **Decadimento temporale** degli stati (`Permanent`, `LongTerm`, `Daily`, `ShortTerm`) con fasce di validità (`Active`, `Uncertain`, `Expired`) per innescare domande empatiche/di verifica.
- **`src/Brain/`** — Risoluzione dei riferimenti temporali (`TemporalResolver`) e coniugazione italiana (`ItalianConjugator`).
- **`src/IO/`** — Astrazione dei canali di input/output (`ChannelInterface`, `ConsoleChannel`) pronta per futuri canali vocali e visivi.
- **`src/Ugo.php`** — Orchestratore principale del dialogo, dell'apprendimento e dei comandi.

## Requisiti

- **PHP 8.3+** con estensione `pdo_sqlite` abilitata
- **Composer** (per l'autoload PSR-4)
- **Java** + librerie di **Tint** in `tint/lib/` (non versionate nel repository)

## Avvio rapido

```bash
php index.php
```

Comandi testuali integrati:
- `dump` — mostra la timeline degli eventi memorizzati in `data/ugo.sqlite`
- `dimenticare` — resetta la memoria preservando l'identità di UGO
- `uscire` (o `esci`) — termina la sessione

### Test rapidi

```bash
php test-memory.php   # Verifica Event Calculus, decadimento e clipping (senza Tint)
php test-nlp.php      # Verifica analisi morfologica e dipendenze via Tint
```

## Roadmap

- [ ] Benchmark di analizzatori alternativi a Tint (es. UDPipe / Morph-it!) dietro `LinguisticAnalyzerInterface`
- [ ] Estensione del motore di inferenza (regole e quantificatori in stile Prolog)
- [ ] Gestione della persistenza multi-utente e risoluzione di entità anonime
- [ ] Canali multisensoriali: sintesi vocale (altoparlanti), ascolto (microfono) e visione (telecamera)
