<?php

namespace App\Support;

use App\Models\AttivitaTrovata;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Cosa leggono Google e gli altri motori nelle schede pubbliche (Max 20/12/2026): dati strutturati schema.org
 * (attività locale, elenco del paese, briciole di pane), titolo e descrizione. Solo dati già visibili nella pagina:
 * niente email, recensioni, orari o voti inventati.
 */
class SchedaGoogle
{
    /** Tipo schema.org dalla categoria della mappa libera (OpenStreetMap); se non lo conosciamo, LocalBusiness. */
    private const TIPI = [
        'pharmacy' => 'Pharmacy', 'chemist' => 'HealthAndBeautyBusiness', 'bakery' => 'Bakery', 'pastry' => 'Bakery',
        'restaurant' => 'Restaurant', 'fast_food' => 'FastFoodRestaurant', 'cafe' => 'CafeOrCoffeeShop', 'bar' => 'BarOrPub', 'pub' => 'BarOrPub',
        'ice_cream' => 'IceCreamShop', 'hotel' => 'Hotel', 'guest_house' => 'BedAndBreakfast', 'hairdresser' => 'HairSalon', 'beauty' => 'BeautySalon',
        'insurance' => 'InsuranceAgency', 'car_repair' => 'AutoRepair', 'car_parts' => 'AutoPartsStore', 'car' => 'AutoDealer', 'motorcycle' => 'MotorcycleDealer',
        'tyres' => 'TireShop', 'hardware' => 'HardwareStore', 'doityourself' => 'HardwareStore', 'builder' => 'GeneralContractor', 'electrician' => 'Electrician',
        'plumber' => 'Plumber', 'butcher' => 'Store', 'supermarket' => 'GroceryStore', 'convenience' => 'ConvenienceStore', 'clothes' => 'ClothingStore',
        'shoes' => 'ShoeStore', 'jewelry' => 'JewelryStore', 'florist' => 'Florist', 'furniture' => 'FurnitureStore', 'computer' => 'ComputerStore',
        'electronics' => 'ElectronicsStore', 'mobile_phone' => 'MobilePhoneStore', 'optician' => 'Optician', 'estate_agent' => 'RealEstateAgent',
        'wine' => 'LiquorStore', 'tobacco' => 'Store', 'newsagent' => 'Store', 'stationery' => 'OfficeEquipmentStore', 'books' => 'BookStore',
        'physiotherapist' => 'MedicalBusiness', 'doctors' => 'MedicalClinic', 'dentist' => 'Dentist', 'funeral_directors' => 'FuneralHome',
        'mall' => 'ShoppingCenter', 'tiles' => 'HomeGoodsStore', 'wholesale' => 'Store', 'cheese' => 'Store', 'gym' => 'ExerciseGym',
        'travel_agency' => 'TravelAgency', 'fuel' => 'GasStation', 'carpenter' => 'HomeAndConstructionBusiness', 'advertising_agency' => 'ProfessionalService', 'engineer' => 'ProfessionalService', 'laboratory' => 'MedicalBusiness',
    ];

    public static function tipo(?string $categoriaChiave): string
    {
        return self::TIPI[(string) $categoriaChiave] ?? 'LocalBusiness';
    }

    /** «Farmacia Mele a Senise: indirizzo e telefono». */
    public static function titolo(AttivitaTrovata $a): string
    {
        $cosa = match (true) {
            filled($a->indirizzo) && filled($a->telefono) => __('indirizzo e telefono'),
            filled($a->telefono) => __('telefono'),
            default => __('dove si trova'),
        };

        return __(':nome a :comune: :cosa', ['nome' => $a->nome, 'comune' => $a->comune, 'cosa' => $cosa]);
    }

    /** Una frase con i dati veri della scheda, sotto i 160 caratteri. */
    public static function descrizione(AttivitaTrovata $a): string
    {
        $pezzi = array_filter([
            $a->categoria ? __(':categoria a :comune.', ['categoria' => $a->categoria, 'comune' => $a->comune]) : __('Attività a :comune.', ['comune' => $a->comune]),
            $a->indirizzo ? __('Indirizzo: :indirizzo.', ['indirizzo' => $a->indirizzo]) : null,
            $a->telefono ? __('Telefono: :telefono.', ['telefono' => $a->telefono]) : null,
            __('Portami lì con la mappa.'),
        ]);

        return Str::limit(implode(' ', $pezzi), 158);
    }

    /** Dati strutturati della scheda: l'attività e le briciole di pane. */
    public static function perScheda(AttivitaTrovata $a): array
    {
        $attivita = array_filter([
            '@type' => self::tipo($a->categoria_chiave),
            '@id' => $a->urlPubblico().'#attivita',
            'name' => $a->nome,
            'url' => $a->sito ?: null,
            'telephone' => $a->telefono ?: null,
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $a->indirizzo ? trim(preg_replace('/,?\s*'.preg_quote($a->comune, '/').'\s*$/iu', '', $a->indirizzo)) ?: null : null,
                'addressLocality' => $a->comune,
                'addressCountry' => 'IT',
            ]),
            'geo' => $a->lat !== null ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $a->lat, 'longitude' => (float) $a->lon] : null,
            'hasMap' => $a->mappa(),
            'sameAs' => array_values(array_filter((array) $a->social)) ?: null,
            'description' => $a->categoria ?: null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);

        return ['@context' => 'https://schema.org', '@graph' => [$attivita, self::briciole([
            [__('Attività a :comune', ['comune' => $a->comune]), route('schede.comune', Str::slug($a->comune))],
            [$a->nome, $a->urlPubblico()],
        ])]];
    }

    /** Dati strutturati della pagina del paese: l'elenco delle schede (con il loro tipo) e le briciole di pane. */
    public static function perPaese(string $comune, Collection $schede): array
    {
        $url = route('schede.comune', Str::slug($comune));
        $elenco = $schede->values()->map(fn (AttivitaTrovata $a, int $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'url' => $a->urlPubblico(), 'name' => $a->nome,
        ])->all();

        return ['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'ItemList', '@id' => $url.'#elenco', 'name' => __('Attività a :comune', ['comune' => $comune]), 'numberOfItems' => count($elenco), 'itemListElement' => $elenco],
            self::briciole([[__('Attività a :comune', ['comune' => $comune]), $url]]),
        ]];
    }

    /** JSON sicuro dentro <script> (niente «</script>» che chiude il tag). */
    public static function json(array $dati): string
    {
        return json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    private static function briciole(array $voci): array
    {
        $voci = [['inm35.it', route('welcome')], ...$voci];

        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn ($v, $i) => [
            '@type' => 'ListItem', 'position' => $i + 1, 'name' => $v[0], 'item' => $v[1],
        ], $voci, array_keys($voci))];
    }
}
