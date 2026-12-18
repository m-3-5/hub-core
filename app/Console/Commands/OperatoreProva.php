<?php

namespace App\Console\Commands;

use App\Models\Operatore\Operatore;
use App\Models\Tenant;
use App\Support\BuyerChat;
use Illuminate\Console\Command;

/**
 * L'attività di prova per gli operatori (Max Junior): dati finti, fuori dalla ricerca del paese,
 * con un messaggio di un cliente finto da cui partire. La chiave la crea Max dal pannello (Operatori e bot).
 */
class OperatoreProva extends Command
{
    protected $signature = 'hub:operatore-prova {--slug=prova-max-junior} {--operatore=Max Junior} {--email-cliente=cliente.prova@example.com : email finta del cliente di prova (serve per la chat; example.com non riceve posta)}';

    protected $description = 'Crea l\'attività di prova per l\'API operatore, con un messaggio di un cliente finto';

    public function handle(): int
    {
        $slug = (string) $this->option('slug');
        $tenant = Tenant::firstOrCreate(['slug' => $slug], [
            'name' => 'Boulangerie Prova (test operatore)',
            'type' => 'azienda',
            'plan' => 'demo',
            'subscription_status' => 'trialing',
            'trial_ends_at' => now()->addYear(),
            'comune' => null, // fuori dalla ricerca del paese
            'settings' => ['prova_operatore' => true, 'first_module' => 'website'],
        ]);

        if (! $tenant->customerTickets()->exists()) {
            BuyerChat::start($tenant, [
                'name' => 'Claire Test',
                'email' => (string) $this->option('email-cliente'),
                'message' => 'Bonjour, je voudrais un site pour ma boulangerie à Lyon : pain au levain, viennoiseries, gâteaux sur commande.',
            ]);
        }

        $operatore = Operatore::firstOrCreate(['nome' => (string) $this->option('operatore')]);

        $this->info('Attività di prova: '.$tenant->slug.' (id '.$tenant->id.')');
        $this->info('Operatore: '.$operatore->nome.' (id '.$operatore->id.')');
        $this->line('Ora Max apre /admin/operatori, crea la chiave per «'.$operatore->nome.'» con attività «'.$tenant->slug.'» e la incolla nell\'inserimento sicuro di Muse.');

        return self::SUCCESS;
    }
}
