<?php

namespace App\Support;

use App\Models\AttivitaTrovata;
use App\Models\ModificaTitolare;
use App\Models\RichiestaTitolare;
use App\Models\SegnalazioneTitolare;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\AvvisoPrenotazioneNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use M35\HubSitebuilder\Models\GeneratedSite;
use M35\HubSitebuilder\Services\SiteOwners;
use M35\HubSitebuilder\Services\SiteTranslations;

/**
 * Strada C (Max 29/12/2026): le modifiche di chi ha preso una scheda.
 *
 * - foto, testi, orari, prodotti vanno online da soli;
 * - nome, telefono, indirizzo, sedi, partita IVA e link social aspettano Max, a meno che siano uguali ai dati verificati
 *   (quelli della scheda o il cellulare che Max ha chiamato);
 * - 1) nei primi 30 giorni dopo la presa della scheda aspetta Max tutto;
 * - 2) ogni modifica si salva prima/dopo: Max la può annullare;
 * - 3) quando cambia un dato importante, Max ha un tasto per avvisare su WhatsApp il numero di prima;
 * - 4) se qualcuno segnala «Non è la sua attività», tutto aspetta Max finché non decide;
 * - 5) si modifica solo con l'email confermata (il cellulare l'ha confermato Max chiamandolo o il codice WhatsApp).
 *
 * Le modifiche si salvano per «percorsi» (answers.tagline, answers.info.address, tenant.phone…): accettare o annullare
 * cambia solo quei pezzi, così le altre modifiche fatte nel frattempo restano.
 */
class ModificheTitolare
{
    public const PROVA_GIORNI = 30;

    /** Dati che il sistema scrive da solo (traduzioni, Facebook, opzioni…): non sono modifiche del titolare. */
    private const SISTEMA = ['i18n', 'addons', 'news', 'facebook_works', 'offline_at', 'blocked_at', 'lingua'];

    /** Le parti di «info» che sono orari: vanno online da sole. Il resto di info (indirizzo, sedi, social, P.IVA) no. */
    private const ORARI = ['hours', 'days', 'week', 'same_hours', 'schedule'];

    private const ETICHETTE = [
        'tenant.name' => 'Nome dell\'attività', 'tenant.phone' => 'Telefono', 'tenant.address' => 'Indirizzo',
        'answers.tagline' => 'Frase in alto', 'answers.services' => 'Servizi', 'answers.brands' => 'Marchi', 'answers.cta_label' => 'Pulsante',
        'answers.extras' => 'Testi', 'answers.extra' => 'Testi', 'answers.media' => 'Foto e logo', 'answers.reviews' => 'Recensioni', 'answers.brand_logos' => 'Loghi dei marchi',
        'answers.info.address' => 'Indirizzo', 'answers.info.hours' => 'Orari', 'answers.info.days' => 'Orari', 'answers.info.week' => 'Orari',
        'answers.info.same_hours' => 'Orari', 'answers.info.schedule' => 'Orari', 'answers.info.facebook' => 'Facebook', 'answers.info.instagram' => 'Instagram',
        'answers.info.vat' => 'Partita IVA', 'answers.info.sede_nome' => 'Nome della sede', 'answers.info.sedi' => 'Altre sedi',
    ];

    /** La richiesta approvata con cui questa attività ha preso una scheda (null: non è il sito di una scheda). */
    public static function richiesta(Tenant $tenant): ?RichiestaTitolare
    {
        return RichiestaTitolare::with('scheda')->where('tenant_id', $tenant->id)->where('stato', 'approvata')->latest('deciso_at')->first();
    }

    /** Le regole valgono solo per chi ha preso una scheda. */
    public static function sorvegliato(Tenant $tenant): bool
    {
        return RichiestaTitolare::where('tenant_id', $tenant->id)->where('stato', 'approvata')->exists();
    }

    /** Protezione 5: chi modifica ha l'email confermata. Null se può, altrimenti il messaggio. */
    public static function bloccato(Tenant $tenant, ?User $user): ?string
    {
        if (! $user || $user->isSuperAdmin() || ! self::sorvegliato($tenant)) {
            return null; // senza account si arriva solo dal link segreto mandato per email
        }
        if (\App\Services\GuestAccount::isGuestUser($user) || $tenant->isGuestPending() || (! $user->email_verified_at && ! $tenant->guest_verified_at)) {
            return __('Prima di cambiare il sito conferma la tua email: così sappiamo chi fa le modifiche.');
        }

        return null;
    }

    /** Com'è ora il sito (solo le parti del titolare). */
    public static function foto(Tenant $tenant): array
    {
        $tenant = Tenant::find($tenant->id);
        $answers = GeneratedSite::where('tenant_id', $tenant->id)->value('answers');
        $answers = is_string($answers) ? json_decode($answers, true) : ($answers ?? []);

        return ['answers' => Arr::except((array) $answers, self::SISTEMA), 'tenant' => ['name' => $tenant->name, 'phone' => $tenant->phone, 'address' => $tenant->address]];
    }

    /**
     * Dopo che il titolare ha salvato: se qualcosa deve aspettare Max, il sito torna com'era e la modifica resta in attesa.
     *
     * @return bool true = in attesa di Max
     */
    public static function dopo(Tenant $tenant, array $prima, ?User $user, string $via = 'app'): bool
    {
        if ($user?->isSuperAdmin() || ! ($r = self::richiesta($tenant))) {
            return false;
        }
        $dopo = self::foto($tenant);
        $percorsi = self::cambiati($prima, $dopo);
        if (! $percorsi) {
            return false;
        }
        $importanti = array_values(array_filter($percorsi, fn ($p) => self::importante($p) && ! self::verificato($p, Arr::get($dopo, $p), $r)));
        $motivo = SegnalazioneTitolare::where('tenant_id', $tenant->id)->where('stato', 'aperta')->exists() ? 'segnalata'
            : ($r->deciso_at && $r->deciso_at->gt(now()->subDays(self::PROVA_GIORNI)) ? 'prova' : ($importanti ? 'dati' : null));
        $chi = ['nome' => $user?->name ?: $r->nome, 'email' => $user?->email ?: SiteOwners::for($tenant)->first()?->email, 'cellulare' => $r->telefono, 'via' => $via];

        if ($motivo === null) {
            $m = self::registra($tenant, $r, $user, $chi, $percorsi, $prima, $dopo, 'automatica', null);
            if (array_filter($percorsi, fn ($p) => self::importante($p))) {
                self::scriviAMax('ℹ️ '.$tenant->name.' ha cambiato dati uguali a quelli della scheda (passati da soli).', $m, 'Apri lo storico');
            }

            return false;
        }

        // Il sito torna com'era; la modifica (anche insieme a quella che già aspettava) resta a Max.
        self::metti($tenant, $prima, $percorsi);
        $m = ModificaTitolare::where('tenant_id', $tenant->id)->where('stato', 'in_attesa')->first();
        if ($m) {
            $m->update([
                'campi' => array_values(array_unique([...$m->campi, ...$percorsi])),
                'dopo' => self::unisci($m->dopo, $dopo, $percorsi),
                'motivo' => $motivo, 'chi' => $chi, 'user_id' => $user?->id ?? $m->user_id,
            ]);
        } else {
            $m = self::registra($tenant, $r, $user, $chi, $percorsi, $prima, $dopo, 'in_attesa', $motivo);
        }
        self::scriviAMax('✏️ '.$tenant->name.' ha cambiato il sito: aspetta te ('.self::motivoTesto($m->motivo).').', $m, 'Accetta o rifiuta');

        return true;
    }

    public static function approva(ModificaTitolare $m): void
    {
        if (! $m->inAttesa()) {
            return;
        }
        self::metti($m->tenant, $m->dopo, $m->campi);
        $m->update(['stato' => 'approvata', 'deciso_at' => now()]);
        self::traduci($m->tenant);
        self::avvisaTitolare($m, __('La tua modifica al sito è online'), __('Max ha controllato la modifica che hai fatto: ora tutti la vedono.'));
    }

    public static function rifiuta(ModificaTitolare $m): void
    {
        if (! $m->inAttesa()) {
            return;
        }
        $m->update(['stato' => 'rifiutata', 'deciso_at' => now()]);
        self::avvisaTitolare($m, __('La tua modifica al sito non è stata accettata'), __('Max non ha messo online la modifica che hai fatto. Se vuoi sapere perché, scrivigli dalla tua app.'));
    }

    /** Protezione 2: torna alla versione di prima, solo per i pezzi di questa modifica. */
    public static function annulla(ModificaTitolare $m): void
    {
        if (! $m->applicata()) {
            return;
        }
        self::metti($m->tenant, $m->prima, $m->campi);
        $m->update(['stato' => 'annullata', 'deciso_at' => now()]);
        self::traduci($m->tenant);
    }

    /** Protezione 4: qualcuno dice che chi ha preso la scheda non è il titolare. */
    public static function segnala(AttivitaTrovata $scheda, array $dati): SegnalazioneTitolare
    {
        $s = SegnalazioneTitolare::create([
            'attivita_trovata_id' => $scheda->id, 'tenant_id' => $scheda->tenant_id, 'nome' => $dati['nome'], 'telefono' => $dati['telefono'],
            'messaggio' => $dati['messaggio'] ?? null, 'consenso_at' => now(), 'stato' => 'aperta',
        ]);
        $url = route('admin.modifiche.index');
        WhatsApp::aMax('🚩 Segnalazione: «'.$scheda->nome.'» ('.$scheda->comune.') non sarebbe di chi l\'ha presa. Da ora le modifiche aspettano te.'."\nApri: ".$url);
        self::email('[Schede] 🚩 Segnalazione su '.$scheda->nome, [
            'Chi segnala: '.$s->nome.' · cellulare '.$s->telefono.' · ti autorizza a chiamarlo o scrivergli',
            'Scheda: '.$scheda->nome.' ('.$scheda->comune.')'.($scheda->telefono ? ' · tel. della scheda '.$scheda->telefono : ''),
            'Messaggio: '.($s->messaggio ?: '—'),
            'Da ora ogni modifica del sito aspetta te finché non decidi.',
        ], 'Apri le modifiche', $url);

        return $s;
    }

    /** La segnalazione è vera: la scheda torna libera, il sito si nasconde, le modifiche in attesa si scartano. */
    public static function togliScheda(SegnalazioneTitolare $s): void
    {
        $s->update(['stato' => 'vera', 'deciso_at' => now()]);
        if ($s->tenant_id) {
            RichiestaTitolare::where('tenant_id', $s->tenant_id)->where('attivita_trovata_id', $s->attivita_trovata_id)->where('stato', 'approvata')
                ->update(['stato' => 'revocata', 'deciso_at' => now()]);
            ModificaTitolare::where('tenant_id', $s->tenant_id)->where('stato', 'in_attesa')->update(['stato' => 'rifiutata', 'deciso_at' => now()]);
        }
        $s->scheda?->update(['tenant_id' => null]);
    }

    public static function segnalazioneFalsa(SegnalazioneTitolare $s): void
    {
        $s->update(['stato' => 'falsa', 'deciso_at' => now()]);
    }

    /** Protezione 3: il messaggio WhatsApp che Max manda col suo telefono al numero di prima (un tocco, lo decide lui). */
    public static function linkAvviso(ModificaTitolare $m): ?string
    {
        $importanti = array_values(array_filter($m->campi, fn ($p) => self::importante($p)));
        $vecchio = WhatsApp::cellulare($m->prima['tenant']['phone'] ?? null) ?? WhatsApp::cellulare($m->richiesta?->scheda?->telefono);
        if (! $importanti || ! $vecchio) {
            return null;
        }
        $cosa = implode(', ', array_unique(array_map(fn ($p) => mb_strtolower(self::etichetta($p)), $importanti)));
        $testo = 'Ciao, sono Max di inm35.it. Sul sito di '.($m->prima['tenant']['name'] ?? $m->tenant->name).' è stato cambiato: '.$cosa
            .'. Se non sei stato tu, rispondimi a questo messaggio e lo rimetto com\'era.';

        return 'https://wa.me/'.$vecchio.'?text='.rawurlencode($testo);
    }

    public static function etichetta(string $percorso): string
    {
        return self::ETICHETTE[$percorso] ?? ucfirst(str_replace(['answers.info.', 'answers.', 'tenant.', '_'], ['', '', '', ' '], $percorso));
    }

    public static function motivoTesto(?string $motivo): string
    {
        return match ($motivo) {
            'prova' => 'primi '.self::PROVA_GIORNI.' giorni',
            'segnalata' => 'c\'è una segnalazione',
            'dati' => 'cambiano nome, telefono, indirizzo o link',
            default => 'passata da sola',
        };
    }

    /** Un valore leggibile per la pagina di Max. */
    public static function testo(mixed $v): string
    {
        if ($v === null || $v === '' || $v === []) {
            return '—';
        }
        if (is_scalar($v)) {
            return (string) $v;
        }
        if (array_is_list($v) && ! array_filter($v, fn ($x) => ! is_scalar($x))) {
            return implode(' · ', $v);
        }

        return mb_strimwidth(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 600, '…');
    }

    // ── interni ───────────────────────────────────────────────────────────────

    /** @return list<string> */
    private static function cambiati(array $prima, array $dopo): array
    {
        $out = [];
        foreach (['name', 'phone', 'address'] as $k) {
            if (trim((string) ($prima['tenant'][$k] ?? '')) !== trim((string) ($dopo['tenant'][$k] ?? ''))) {
                $out[] = 'tenant.'.$k;
            }
        }
        $a = $prima['answers'];
        $b = $dopo['answers'];
        foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $k) {
            if ($k === 'info') {
                $ia = (array) ($a['info'] ?? []);
                $ib = (array) ($b['info'] ?? []);
                foreach (array_unique([...array_keys($ia), ...array_keys($ib)]) as $s) {
                    if (self::norma($ia[$s] ?? null) !== self::norma($ib[$s] ?? null)) {
                        $out[] = 'answers.info.'.$s;
                    }
                }
            } elseif (self::norma($a[$k] ?? null) !== self::norma($b[$k] ?? null)) {
                $out[] = 'answers.'.$k;
            }
        }

        return $out;
    }

    private static function norma(mixed $v): string
    {
        return ($v === null || $v === '' || $v === []) ? '' : json_encode($v, JSON_UNESCAPED_UNICODE);
    }

    private static function importante(string $p): bool
    {
        return str_starts_with($p, 'tenant.') || (str_starts_with($p, 'answers.info.') && ! in_array(substr($p, 13), self::ORARI, true));
    }

    /** Il dato nuovo è uguale a quello già verificato (scheda o cellulare chiamato da Max): passa da solo. */
    private static function verificato(string $p, mixed $nuovo, RichiestaTitolare $r): bool
    {
        $s = $r->scheda;
        if (! $s || ! is_scalar($nuovo) || trim((string) $nuovo) === '') {
            return false;
        }
        $cifre = fn ($x) => substr(preg_replace('/\D/', '', (string) $x), -9);
        $parole = fn ($x) => preg_replace('/[^a-z0-9]/', '', mb_strtolower(\Illuminate\Support\Str::ascii((string) $x)));

        return match ($p) {
            'tenant.phone' => in_array($cifre($nuovo), array_filter([$cifre($s->telefono), $cifre($r->telefono)]), true),
            'tenant.name' => $parole($nuovo) === $parole($s->nome),
            'tenant.address', 'answers.info.address' => $s->indirizzo && $parole($nuovo) === $parole($s->indirizzo),
            'answers.info.facebook', 'answers.info.instagram' => ($n = $parole($nuovo)) !== '' && collect([$s->sito, ...(array) $s->social])->filter()
                ->contains(fn ($x) => $parole($x) === $n),
            default => false,
        };
    }

    /** Scrive nel sito i valori di $foto, solo per i percorsi dati (il resto resta com'è adesso). */
    private static function metti(Tenant $tenant, array $foto, array $percorsi): void
    {
        $site = GeneratedSite::where('tenant_id', $tenant->id)->first();
        $answers = $site?->answers ?? [];
        $t = [];
        foreach ($percorsi as $p) {
            if (str_starts_with($p, 'tenant.')) {
                $t[substr($p, 7)] = $foto['tenant'][substr($p, 7)] ?? null;

                continue;
            }
            $chiave = substr($p, 8); // dopo «answers.»
            if (Arr::has($foto['answers'], $chiave)) {
                Arr::set($answers, $chiave, Arr::get($foto['answers'], $chiave));
            } else {
                Arr::forget($answers, $chiave);
            }
        }
        if ($site) {
            $site->forceFill(['answers' => $answers, 'last_edited_at' => now()])->save();
        }
        if ($t) {
            Tenant::whereKey($tenant->id)->update($t);
        }
    }

    private static function unisci(array $base, array $dopo, array $percorsi): array
    {
        foreach ($percorsi as $p) {
            $chiave = str_starts_with($p, 'tenant.') ? $p : 'answers.'.substr($p, 8);
            Arr::set($base, $chiave, Arr::get($dopo, $chiave));
        }

        return $base;
    }

    private static function registra(Tenant $t, RichiestaTitolare $r, ?User $u, array $chi, array $percorsi, array $prima, array $dopo, string $stato, ?string $motivo): ModificaTitolare
    {
        return ModificaTitolare::create([
            'tenant_id' => $t->id, 'richiesta_titolare_id' => $r->id, 'user_id' => $u?->id, 'chi' => $chi, 'campi' => $percorsi,
            'prima' => $prima, 'dopo' => $dopo, 'stato' => $stato, 'motivo' => $motivo, 'deciso_at' => $stato === 'automatica' ? now() : null,
        ]);
    }

    private static function traduci(Tenant $tenant): void
    {
        try {
            if ($site = GeneratedSite::where('tenant_id', $tenant->id)->first()) {
                app(SiteTranslations::class)->refresh($site);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function scriviAMax(string $testo, ModificaTitolare $m, string $tasto): void
    {
        $url = route('admin.modifiche.show', $m);
        if ($m->inAttesa()) {
            WhatsApp::aMax($testo."\nApri: ".$url);
        }
        $chi = $m->chi;
        self::email('[Schede] '.$testo, [
            'Chi ha modificato: '.($chi['nome'] ?? '—').' · email '.($chi['email'] ?? '—').' · cellulare '.($chi['cellulare'] ?? '—').($chi['via'] === 'link' ? ' (dal link segreto)' : ''),
            'Cosa cambia: '.implode(', ', array_unique(array_map([self::class, 'etichetta'], $m->campi))),
            ...(self::linkAvviso($m) ? ['Per avvisare il numero di prima su WhatsApp: '.self::linkAvviso($m)] : []),
        ], $tasto, $url);
    }

    private static function email(string $oggetto, array $righe, string $tasto, string $url): void
    {
        $to = config('mail.leads_monitor_email');
        if (! $to) {
            return;
        }
        try {
            Notification::route('mail', $to)->notify((new AvvisoPrenotazioneNotification($oggetto, $righe, $tasto, $url))->locale('it'));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function avvisaTitolare(ModificaTitolare $m, string $oggetto, string $riga): void
    {
        $owners = SiteOwners::for($m->tenant);
        if ($owners->isEmpty()) {
            return;
        }
        try {
            Notification::send($owners, new AvvisoPrenotazioneNotification($oggetto, [$riga], __('Vai alla tua app'), route('app.home', $m->tenant)));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
