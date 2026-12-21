<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un messaggio della chat di Junior nell'app: del titolare, di Junior (Gemini), di Max automatico, di Muse o del sistema. */
class ChatJuniorMessaggio extends Model
{
    protected $table = 'chat_junior_messaggi';

    public const RUOLI = ['utente', 'junior', 'max', 'muse', 'sistema'];

    protected $fillable = ['tenant_id', 'user_id', 'ruolo', 'testo', 'azioni', 'richiesta_id'];

    protected $casts = ['azioni' => 'array'];

    /** Muse scrive nella chat quando aggiorna una richiesta nata lì (o da «Crea con Max Junior»). */
    public static function daMuse(RichiestaMaxJunior $r): void
    {
        $testo = match ($r->stato) {
            'in_lavoro' => __('Ho preso il lavoro e ci sto lavorando.'),
            'pronta' => __('La bozza è pronta: guardala e decidi tu se va online.'),
            'annullata' => __('Ho fermato questo lavoro.'),
            default => null,
        };
        if ($testo === null) {
            return;
        }
        if ($r->nota) {
            $testo .= "\n".$r->nota;
        }
        $azioni = null;
        if ($r->stato === 'pronta') {
            // la scheda della bozza in chat: miniatura, titolo, tipo, stato; si apre l'anteprima grande (Max 21/12/2026)
            $azioni = $r->approvazione_id
                ? [['bozza' => (int) $r->approvazione_id]]
                : [['etichetta' => __('Aiuto e assistenza'), 'url' => route('admin.aiuto.show', $r->tenant)]];
        }
        static::create(['tenant_id' => $r->tenant_id, 'ruolo' => 'muse', 'testo' => $testo, 'azioni' => $azioni, 'richiesta_id' => $r->id]);
    }
}
