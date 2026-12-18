<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/** Una richiesta di appuntamento nell'agenda di M 3.5 (inizio e fine in UTC). */
class Appuntamento extends Model
{
    protected $table = 'appuntamenti';

    protected $fillable = ['inizio', 'fine', 'stato', 'nome', 'email', 'telefono', 'attivita', 'messaggio', 'risposta', 'lingua', 'risposta_at'];

    protected function casts(): array
    {
        return ['inizio' => 'datetime', 'fine' => 'datetime', 'risposta_at' => 'datetime'];
    }

    /** Richieste in attesa e appuntamenti confermati: quell'ora non si può più prendere. */
    public function scopeOccupa(Builder $q): Builder
    {
        return $q->whereIn('stato', ['richiesta', 'confermato']);
    }

    public function inizioRoma(): Carbon
    {
        return $this->inizio->copy()->timezone(config('agenda.fuso'));
    }

    public function fineRoma(): Carbon
    {
        return $this->fine->copy()->timezone(config('agenda.fuso'));
    }

    /** Link firmato per Max: apre la richiesta con i tasti Conferma / Rifiuta, senza password. */
    public function linkMax(): string
    {
        return URL::signedRoute('appuntamento.gestisci', $this, now()->addDays(60));
    }

    /** Link a Google Calendar con l'appuntamento già compilato (per il cliente e per Max). */
    public function linkGoogle(string $titolo): string
    {
        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $titolo,
            'dates' => $this->inizio->copy()->utc()->format('Ymd\THis\Z').'/'.$this->fine->copy()->utc()->format('Ymd\THis\Z'),
            'details' => trim(($this->attivita ? $this->attivita."\n" : '').($this->telefono ? 'Tel. '.$this->telefono : '')),
        ]);
    }
}
