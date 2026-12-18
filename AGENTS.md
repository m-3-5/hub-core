# Hub Core — guida per l'agente AI

Leggi prima **`docs/CONTESTO-PROGETTO.md`**: è la guida unica, aggiornata all'11/12/2026. Contiene chi è Max e come lavorare con lui, i repo, l'architettura, il deploy e lo stato di oggi.

## Repo e ambienti

| Cosa | Dove |
|------|------|
| Hub Laravel (produzione) | `inm35.it` — repo `m-3-5/hub-core` |
| Hub locale | `hub-core.test` (Herd) |
| WordPress Beauty | `beautyofimage.com` — repo separato `beautyofimage` |
| File WP da copiare | `deploy/beautyofimage-wordpress/` (dopo git pull su Plesk) |

## Comandi utili

```bash
php artisan hub:test-mail {email}
php artisan hub:reset-password {email}
php artisan hub:send-access-link {email}
php artisan hub:provision-workspace {slug} --skip-create
```

## Documentazione

- `docs/CONTESTO-PROGETTO.md` — contesto completo
- `docs/STATO-PROGETTO.md` — **stato aggiornato** (cosa è online, cosa manca, problemi aperti)
- `docs/FUNZIONI-INM35.md` — **funzioni per i clienti, credito, Facebook, sito IA e guide pubbliche da tenere allineate** (leggilo prima di cambiare una funzione)
- `docs/MODIFICHE-SICURE.md` — **prompt da incollare in qualsiasi chat IA per modificare inm35.it e piramide35.com senza rompere nulla** (in Claude Code: `/modifica-sicura`)
- `docs/MODULO-PAGAMENTI.md` — servizi Stripe
- `docs/API-OPERATORE.md` — API per gli operatori/bot (Max Junior): chiavi, bozze, approvazioni di Max
- `docs/DEPLOY-PLESK.md` — deploy produzione
- `docs/PIANO-SVILUPPO.md` — roadmap
- `docs/PLAY-STORE.md` — cosa manca per pubblicare l'app su Google Play
- `docs/workspace-credentials.local.md` — credenziali (gitignored, solo locale)

## Regole

- Non committare `.env` né password
- Tenant Beauty: slug `beauty-of-image`; Piramide: `piramide35`
- Promo pubbliche: `/p/{tenant}` archivio, `/p/{tenant}/{slug}` landing
- Bridge WP→Hub: `/auth/wp-bridge` + `HUB_BRIDGE_SECRET`
