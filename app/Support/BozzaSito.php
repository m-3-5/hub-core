<?php

namespace App\Support;

use App\Models\AttivitaTrovata;
use App\Models\Tenant;
use App\Models\User;
use App\Services\GuestAccount;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use M35\HubSitebuilder\Services\SiteArtLibrary;
use M35\HubSitebuilder\Services\SiteContent;
use M35\HubSitebuilder\Services\SiteCopyWriter;

/**
 * Fase 4 del piano (Max 16/12/2026): quando un'attività dice «sì», Max preme «Prepara la bozza del sito» in «Attività trovate».
 * Nasce un'attività ospite con il sito in bozza (testi dell'IA, figura a tema, dati della mappa): non è online e non è nella ricerca.
 * Max manda al titolare il link privato: lo apre, vede il suo sito e lo prende con Google o col codice email (stesso percorso
 * del sito veloce, QuickSiteController). Il sito va online solo dopo che il titolare ha confermato la sua email.
 */
class BozzaSito
{
    public const GIORNI_LINK = 30;

    /** La bozza già preparata per questa attività (finché il titolare non l'ha presa). */
    public static function di(AttivitaTrovata $a): ?Tenant
    {
        return Tenant::query()->where('settings->bozza_da', $a->id)->whereNull('guest_verified_at')->latest('id')->first();
    }

    /** Prepara la bozza. null = l'IA non ha risposto (non resta niente nel database). */
    public static function prepara(AttivitaTrovata $a, SiteCopyWriter $writer): ?Tenant
    {
        if ($t = self::di($a)) {
            return $t;
        }
        $nome = trim($a->nome);
        $descrizione = Str::limit(trim(implode('. ', array_filter([
            ($a->categoria ?: 'Attività').' a '.$a->comune,
            $a->indirizzo ? 'In '.$a->indirizzo : null,
            $a->cose_cercate ? 'I clienti cercano: '.implode(', ', array_slice((array) $a->cose_cercate, 0, 5)) : null,
        ]))), 600, '');

        // Prima i testi (con un'attività non ancora salvata): se l'IA non risponde non resta niente nel database.
        $copy = $writer->write(new Tenant(['name' => $nome, 'type' => 'azienda']), $descrizione, $a->comune);
        if (! $copy) {
            return null;
        }

        $tenant = Tenant::create([
            'name' => $nome,
            'type' => 'azienda',
            'slug' => self::slug($nome),
            'phone' => $a->telefono,
            'address' => $a->indirizzo,
            'plan' => 'demo',
            'subscription_status' => 'trialing',
            'trial_ends_at' => now()->addDays((int) config('services.hub_billing.free_days', 30)),
            'guest_verified_at' => null,
            'settings' => ['free_week' => true, 'first_module' => 'website', 'source' => 'bozza-max', 'bozza_da' => $a->id,
                'quick_site' => ['description' => $descrizione, 'comune' => $a->comune]],
        ]);
        $user = User::create(['name' => $nome, 'email' => 'guest-'.Str::uuid().GuestAccount::GUEST_EMAIL_DOMAIN, 'password' => Str::random(40)]);
        $tenant->users()->attach($user->id, ['role' => 'admin']);

        $answers = [
            'tagline' => $copy['tagline'],
            'services' => $copy['services'],
            'cta_label' => $copy['cta_label'],
            'extra' => $copy['about'] ?: null,
            'extras' => $copy['extras'],
            'info' => SiteContent::info(['address' => $a->indirizzo, 'hours' => null]),
            'media' => [],
        ];
        if (empty($answers['extras']['style'])) {
            $answers['extras']['style'] = SiteArtLibrary::style(SiteArtLibrary::sector($tenant, $answers));
        }
        $art = SiteArtLibrary::make($tenant, $answers, SiteContent::heroDir($tenant));
        SiteContent::save($tenant, $answers, $art ? ['svg_path' => $art, 'video_path' => null] : null, draft: true);

        return $tenant;
    }

    /** Il link privato per il titolare (scade dopo 30 giorni; dopo, Max ne fa uno nuovo). */
    public static function link(Tenant $tenant): string
    {
        return URL::temporarySignedRoute('bozza-sito.apri', now()->addDays(self::GIORNI_LINK), ['tenant' => $tenant]);
    }

    private static function slug(string $nome): string
    {
        $base = Str::slug($nome) ?: 'attivita';
        $slug = $base;
        $i = 2;
        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
