<?php

namespace M35\HubPayments\Support;

/**
 * Differenze tra le voci vendibili del pannello: stesso flusso (Stripe prodotto + prezzo + Payment Link),
 * cambiano solo tipo, rotte e testi (già tradotti nella lingua della pagina). Servizi e prodotti condividono la tabella payable_services.
 */
class CatalogKind
{
    /**
     * @return array{type: string, route: string, singular: string, plural: string, new: string, quota: bool}
     */
    public static function for(string $type): array
    {
        return match ($type) {
            'product' => [
                'type' => 'product',
                'route' => 'products',
                'singular' => __('prodotto'),
                'plural' => __('Prodotti'),
                'new' => __('Nuovo prodotto'),
                'quota' => false,
            ],
            default => [
                'type' => 'service',
                'route' => 'services',
                'singular' => __('servizio'),
                'plural' => __('Servizi a pagamento'),
                'new' => __('Nuovo servizio'),
                'quota' => true,
            ],
        };
    }
}
