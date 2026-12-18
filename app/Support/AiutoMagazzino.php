<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Aiuto del Magazzino 35: per ogni pagina un tasto ❓ con cosa si può fare lì, in italiano, inglese e francese.
 * Gli stessi testi formano la guida completa (/magazzino-guida).
 */
class AiutoMagazzino
{
    public const LINGUE = ['it' => 'Italiano', 'en' => 'English', 'fr' => 'Français'];

    /** pagina => lingua => [titolo, [punti]] */
    public const TESTI = [
        'elenco' => [
            'it' => ['Il magazzino', [
                'Qui vedete tutti i vostri prodotti: nome, prezzo, categoria, codice e quanti pezzi avete (il numero a destra; rosso = da riordinare).',
                '📷 Scansiona: inquadrate il codice a barre. Se il prodotto c\'è si apre, se è nuovo lo create col codice già scritto.',
                '＋ Nuovo prodotto: lo aggiungete a mano, con foto, prezzo, pezzi e scorta minima.',
                '🛒 Prenotazioni: le proposte d\'acquisto dei clienti che vi hanno trovato. Rispondete con un tocco.',
                '🔎 Vi hanno cercato: quante volte, negli ultimi 30 giorni, chi cercava nel paese ha trovato i vostri prodotti, e quali.',
                'Cerca nel magazzino e i filtri (Da riordinare, Nascosti, In vetrina, categorie) vi aiutano a trovare subito un prodotto.',
                '📄 Excel e gestionale: caricate il vostro elenco (.xlsx o CSV). Stesso codice = stesso prodotto: si aggiorna, foto e storico restano. Potete anche scaricare tutto in Excel o CSV e usare i modelli vuoti per settore.',
                '🛍️ Vetrina: se attiva, i prodotti che scegliete si vedono in una pagina pubblica con foto e prezzo (anche su Google).',
                'Il cliente non vede mai il vostro magazzino: vede solo che avete quello che cerca e come contattarvi.',
            ]],
            'en' => ['Your stock', [
                'Here you see all your products: name, price, category, code and how many pieces you have (the number on the right; red = reorder).',
                '📷 Scan: frame the barcode. If the product exists it opens, if it is new you create it with the code already filled in.',
                '＋ New product: add it by hand, with photo, price, pieces and minimum stock.',
                '🛒 Bookings: purchase requests from customers who found you. Answer with one tap.',
                '🔎 You were searched: how many times in the last 30 days people searching in town found your products, and which ones.',
                'Search and filters (Reorder, Hidden, Showcase, categories) help you find a product at once.',
                '📄 Excel and software: upload your list (.xlsx or CSV). Same code = same product: it is updated, photos and history stay. You can also download everything and use empty templates by sector.',
                '🛍️ Showcase: if active, the products you choose appear on a public page with photo and price (also on Google).',
                'Customers never see your stock: they only see that you have what they need and how to reach you.',
            ]],
            'fr' => ['Votre stock', [
                'Ici vous voyez tous vos produits : nom, prix, catégorie, code et combien de pièces vous avez (le chiffre à droite ; rouge = à recommander).',
                '📷 Scanner : cadrez le code-barres. Si le produit existe il s\'ouvre, sinon vous le créez avec le code déjà rempli.',
                '＋ Nouveau produit : ajoutez-le à la main, avec photo, prix, pièces et stock minimum.',
                '🛒 Réservations : les demandes d\'achat des clients qui vous ont trouvé. Répondez d\'un geste.',
                '🔎 On vous a cherché : combien de fois, ces 30 derniers jours, les personnes qui cherchaient en ville ont trouvé vos produits, et lesquels.',
                'La recherche et les filtres (À recommander, Masqués, Vitrine, catégories) vous aident à trouver un produit tout de suite.',
                '📄 Excel et logiciel : chargez votre liste (.xlsx ou CSV). Même code = même produit : il est mis à jour, photos et historique restent. Vous pouvez aussi tout télécharger et utiliser les modèles vides par secteur.',
                '🛍️ Vitrine : si elle est active, les produits choisis apparaissent sur une page publique avec photo et prix (aussi sur Google).',
                'Le client ne voit jamais votre stock : il voit seulement que vous avez ce qu\'il cherche et comment vous joindre.',
            ]],
        ],
        'prodotto' => [
            'it' => ['Il prodotto', [
                '−1 quando ne vendete uno, +1 quando ne arriva uno. Il numero al centro sono i pezzi che avete: non va mai sotto zero.',
                'Carico o scarico di più pezzi: scrivete quanti (es. 12 arrivati, −3 venduti) e una nota (fornitore, reso, rotto).',
                'Scorta minima: quando i pezzi arrivano a quel numero, il prodotto diventa «da riordinare» (in rosso, anche nella home dell\'app).',
                '🔎 Si trova nella ricerca: acceso, chi cerca questo prodotto nel paese trova voi. Spento, resta solo nel magazzino.',
                '🛍️ In vetrina: il prodotto si vede nella vostra pagina pubblica, con foto e prezzo (se la vetrina è attiva).',
                'Modifica: nome, codice (o 📷 per scansionarlo), categoria, prezzo, descrizione (scrivete le parole con cui la gente lo chiama: aiuta la ricerca) e foto dal telefono.',
                'Storico: ogni carico e scarico con data, nota e chi l\'ha fatto. Le prenotazioni confermate si scalano da sole.',
                'Togli dal magazzino: cancella il prodotto e il suo storico.',
            ]],
            'en' => ['The product', [
                '−1 when you sell one, +1 when one arrives. The number in the middle is how many you have: it never goes below zero.',
                'Load or unload more pieces: write how many (e.g. 12 arrived, −3 sold) and a note (supplier, return, broken).',
                'Minimum stock: when pieces reach that number, the product becomes "to reorder" (red, also on the app home).',
                '🔎 Found in search: on, people searching for it in town find you. Off, it stays only in your stock.',
                '🛍️ In showcase: the product appears on your public page with photo and price (if the showcase is active).',
                'Edit: name, code (or 📷 to scan it), category, price, description (write the words people use for it: it helps search) and photo from your phone.',
                'History: every load and unload with date, note and who did it. Confirmed bookings are deducted automatically.',
                'Remove from stock: deletes the product and its history.',
            ]],
            'fr' => ['Le produit', [
                '−1 quand vous en vendez un, +1 quand il en arrive un. Le chiffre au centre, ce sont vos pièces : jamais en dessous de zéro.',
                'Entrée ou sortie de plusieurs pièces : écrivez combien (ex. 12 arrivées, −3 vendues) et une note (fournisseur, retour, cassé).',
                'Stock minimum : quand les pièces atteignent ce chiffre, le produit passe « à recommander » (en rouge, aussi sur l\'accueil de l\'app).',
                '🔎 Trouvable dans la recherche : activé, qui cherche ce produit en ville vous trouve. Désactivé, il reste seulement dans le stock.',
                '🛍️ En vitrine : le produit apparaît sur votre page publique avec photo et prix (si la vitrine est active).',
                'Modifier : nom, code (ou 📷 pour le scanner), catégorie, prix, description (écrivez les mots que les gens utilisent : cela aide la recherche) et photo du téléphone.',
                'Historique : chaque entrée et sortie avec date, note et qui l\'a faite. Les réservations confirmées sont déduites toutes seules.',
                'Retirer du stock : supprime le produit et son historique.',
            ]],
        ],
        'scansiona' => [
            'it' => ['Scansiona', [
                'Toccate «Apri la fotocamera» e date il permesso. Inquadrate il codice a barre dentro il riquadro: il telefono vibra e si apre il prodotto.',
                'Se il codice è nuovo si apre «Nuovo prodotto» col codice già scritto: aggiungete nome e pezzi e salvate.',
                'Su iPhone la fotocamera del browser non legge i codici: scrivete il codice nella casella, oppure usate un lettore di codici a barre (Bluetooth o USB) che scrive da solo.',
                'Funziona con i codici dei prodotti (EAN), i vostri codici interni e i QR.',
            ]],
            'en' => ['Scan', [
                'Tap "Open camera" and allow it. Frame the barcode inside the box: the phone vibrates and the product opens.',
                'If the code is new, "New product" opens with the code filled in: add name and pieces and save.',
                'On iPhone the browser camera cannot read barcodes: type the code in the box, or use a barcode reader (Bluetooth or USB) that types it for you.',
                'It works with product codes (EAN), your internal codes and QR codes.',
            ]],
            'fr' => ['Scanner', [
                'Touchez « Ouvrir l\'appareil photo » et autorisez-le. Cadrez le code-barres dans le cadre : le téléphone vibre et le produit s\'ouvre.',
                'Si le code est nouveau, « Nouveau produit » s\'ouvre avec le code rempli : ajoutez le nom et les pièces et enregistrez.',
                'Sur iPhone, l\'appareil photo du navigateur ne lit pas les codes : tapez le code dans la case, ou utilisez un lecteur de codes-barres (Bluetooth ou USB).',
                'Cela marche avec les codes produits (EAN), vos codes internes et les QR codes.',
            ]],
        ],
        'importa' => [
            'it' => ['Controlla il file', [
                'Abbiamo letto il vostro file: per ogni dato (nome, codice, prezzo, pezzi, categoria, descrizione, scorta minima) scegliete la colonna giusta. Quelle riconosciute sono già scelte.',
                'Serve almeno la colonna del nome. Il codice è consigliato: così i caricamenti successivi aggiornano gli stessi prodotti invece di crearne di nuovi.',
                'Spuntate «La prima riga sono i titoli» se la prima riga contiene i nomi delle colonne.',
                'Sotto vedete le prime righe del file per controllare. Poi «Salva i prodotti».',
                'Prezzi come «€ 1.234,50» o «12.5» vanno bene. Oltre i prodotti che potete caricare non si aggiungono: ve lo diciamo. Altri 500 costano 1 €, una volta sola.',
            ]],
            'en' => ['Check the file', [
                'We read your file: for each field (name, code, price, pieces, category, description, minimum stock) choose the right column. Recognised ones are already selected.',
                'The name column is required. The code is recommended: later uploads will update the same products instead of creating new ones.',
                'Tick "The first row is the titles" if the first row contains the column names.',
                'Below you see the first rows to check. Then "Save products".',
                'Prices like "€ 1,234.50" or "12.5" are fine. Products over your limit are not added: we tell you. 500 more cost €1, once.',
            ]],
            'fr' => ['Vérifiez le fichier', [
                'Nous avons lu votre fichier : pour chaque donnée (nom, code, prix, pièces, catégorie, description, stock minimum) choisissez la bonne colonne. Celles reconnues sont déjà choisies.',
                'La colonne du nom est obligatoire. Le code est conseillé : les chargements suivants mettront à jour les mêmes produits.',
                'Cochez « La première ligne contient les titres » si c\'est le cas.',
                'En dessous, les premières lignes pour vérifier. Puis « Enregistrer les produits ».',
                'Les prix comme « 1 234,50 € » ou « 12.5 » vont bien. Au-delà de votre limite, les produits ne sont pas ajoutés : nous vous le disons. 500 de plus coûtent 1 €, une seule fois.',
            ]],
        ],
        'scambio' => [
            'it' => ['Come funziona lo scambio con piramide35', [
                '1. Il cliente scrive cosa cerca in «Cerca nel tuo paese» su piramide35.com (es. «Mi serve un secchio») e il suo paese.',
                '2. Se il prodotto è nel vostro magazzino (e «Si trova» è acceso) vede il vostro nome, Chiama, WhatsApp e i tasti 🛒 Prenota e ❤️ Desideri.',
                '3. ❤️ Desideri: se lo mette da parte per dopo. 🛒 Prenota: sceglie quanti pezzi e vi scrive un messaggio. Non paga niente online.',
                '4. A voi arriva l\'email «Proposta d\'acquisto» con il tasto per aprirla (senza password) e la trovate anche in Magazzino → 🛒 Prenotazioni.',
                '5. Rispondete con ✅ Confermo, ❌ Non disponibile o 💬 Propongo altro. Con Confermo i pezzi si scalano dal magazzino.',
                '6. Il cliente riceve email e avviso sul telefono e vi può scrivere nella chat. Pagamento e ritiro li decidete voi con lui, in negozio.',
                'Il cliente può annullare finché non avete confermato. Ogni cliente può avere al massimo 10 prenotazioni in attesa.',
                'Max (M 3.5) riceve una copia di tutto e può aiutarvi a rispondere.',
            ]],
            'en' => ['How the exchange with piramide35 works', [
                '1. The customer types what they need in "Search your town" on piramide35.com (e.g. "I need a bucket") and their town.',
                '2. If the product is in your stock (and "Findable" is on) they see your name, Call, WhatsApp and the 🛒 Book and ❤️ Wishlist buttons.',
                '3. ❤️ Wishlist: they keep it for later. 🛒 Book: they choose how many and write you a message. Nothing is paid online.',
                '4. You get the "Purchase request" email with a button to open it (no password); you also find it in Stock → 🛒 Bookings.',
                '5. Answer ✅ Confirm, ❌ Not available or 💬 Suggest something else. With Confirm the pieces are deducted from your stock.',
                '6. The customer gets an email and a phone notification and can write to you in the chat. Payment and pickup are agreed with them, in your shop.',
                'The customer can cancel until you confirm. Each customer can have at most 10 pending bookings.',
                'Max (M 3.5) gets a copy of everything and can help you answer.',
            ]],
            'fr' => ['Comment fonctionne l\'échange avec piramide35', [
                '1. Le client écrit ce qu\'il cherche dans « Cherchez dans votre ville » sur piramide35.com (ex. « Il me faut un seau ») et sa ville.',
                '2. Si le produit est dans votre stock (et « Trouvable » est activé), il voit votre nom, Appeler, WhatsApp et les boutons 🛒 Réserver et ❤️ Envies.',
                '3. ❤️ Envies : il le garde pour plus tard. 🛒 Réserver : il choisit la quantité et vous écrit un message. Rien ne se paie en ligne.',
                '4. Vous recevez l\'e-mail « Demande d\'achat » avec un bouton pour l\'ouvrir (sans mot de passe) ; elle est aussi dans Stock → 🛒 Réservations.',
                '5. Répondez ✅ Je confirme, ❌ Pas disponible ou 💬 Je propose autre chose. Avec Je confirme, les pièces sont déduites du stock.',
                '6. Le client reçoit un e-mail et une notification et peut vous écrire dans la discussion. Paiement et retrait se décident avec lui, en magasin.',
                'Le client peut annuler tant que vous n\'avez pas confirmé. Chaque client peut avoir au maximum 10 réservations en attente.',
                'Max (M 3.5) reçoit une copie de tout et peut vous aider à répondre.',
            ]],
        ],
        'prenotazioni' => [
            'it' => ['Le prenotazioni', [
                'Quando un cliente trova un vostro prodotto con «Cerca nel tuo paese» (piramide35.com) può prenotarlo: qui arrivano tutte le proposte d\'acquisto.',
                '⏳ In attesa = dovete ancora rispondere. Toccate una prenotazione per aprirla, rispondere e scrivere al cliente.',
                'Vi arriva anche un\'email per ogni proposta e ogni messaggio, e l\'avviso in «Da fare adesso» nella home dell\'app.',
            ]],
            'en' => ['Bookings', [
                'When a customer finds one of your products with "Search your town" (piramide35.com) they can book it: all purchase requests arrive here.',
                '⏳ Waiting = you still have to answer. Tap a booking to open it, answer and write to the customer.',
                'You also get an email for each request and message, and a reminder in "To do now" on the app home.',
            ]],
            'fr' => ['Les réservations', [
                'Quand un client trouve un de vos produits avec « Cherchez dans votre ville » (piramide35.com), il peut le réserver : toutes les demandes arrivent ici.',
                '⏳ En attente = vous devez encore répondre. Touchez une réservation pour l\'ouvrir, répondre et écrire au client.',
                'Vous recevez aussi un e-mail pour chaque demande et message, et un rappel dans « À faire » sur l\'accueil de l\'app.',
            ]],
        ],
        'prenotazione' => [
            'it' => ['La proposta d\'acquisto', [
                'In alto: chi prenota, cosa e quanti pezzi, e i vostri pezzi in magazzino.',
                '✅ Confermo: il cliente riceve la conferma e i pezzi si scalano da soli dal magazzino.',
                '❌ Non disponibile: il cliente lo sa subito, con un messaggio gentile.',
                '💬 Propongo altro: scrivete prezzo, data o un prodotto simile. Il cliente può rispondere in chat.',
                'La chat sotto è con il cliente: lui la vede nell\'app piramide35 e riceve un avviso sul telefono e un\'email.',
                'Il cliente paga e ritira da voi, come preferite: qui non si paga niente online.',
            ]],
            'en' => ['The purchase request', [
                'At the top: who is booking, what and how many, and your pieces in stock.',
                '✅ Confirm: the customer gets the confirmation and the pieces are deducted from your stock.',
                '❌ Not available: the customer knows at once, with a polite message.',
                '💬 Suggest something else: write a price, a date or a similar product. The customer can answer in the chat.',
                'The chat below is with the customer: they see it in the piramide35 app and get a phone notification and an email.',
                'The customer pays and collects at your shop, as you prefer: nothing is paid online here.',
            ]],
            'fr' => ['La demande d\'achat', [
                'En haut : qui réserve, quoi et combien, et vos pièces en stock.',
                '✅ Je confirme : le client reçoit la confirmation et les pièces sont déduites du stock.',
                '❌ Pas disponible : le client le sait tout de suite, avec un message aimable.',
                '💬 Je propose autre chose : écrivez un prix, une date ou un produit similaire. Le client peut répondre dans la discussion.',
                'La discussion en dessous est avec le client : il la voit dans l\'app piramide35 et reçoit une notification et un e-mail.',
                'Le client paie et retire chez vous, comme vous préférez : rien ne se paie en ligne ici.',
            ]],
        ],
    ];

    /** Aiuto della pagina di Max /admin/prenotazioni (non va nella guida pubblica). */
    public const ADMIN = [
        'it' => ['Prenotazioni e chat (Max)', [
            'Qui vedi tutte le prenotazioni di tutti i negozi, le più recenti in alto. ⏳ = il negozio non ha ancora risposto.',
            'Interruttore «Email ai negozi»: ACCESE = la proposta arriva al negozio e a te la copia; spente = arriva solo a te e avvisi tu il negozio.',
            'Tocca una prenotazione: puoi rispondere al posto del negozio (✅ ❌ 💬) e scrivere al cliente. Nell\'app del cliente i tuoi messaggi sono firmati «Piramide 3.5».',
            'Ricevi sempre un\'email per ogni proposta, risposta e messaggio. Il riquadro «🛒 Prenotazioni e chat» nella dashboard mostra quante sono in attesa.',
            'Il cliente vede tutto in piramide35.com → Paese → Cerca nel tuo paese → 🛒 Prenotazioni.',
        ]],
        'en' => ['Bookings and chat (Max)', [
            'All bookings of all shops, newest first. ⏳ = the shop has not answered yet.',
            '"Emails to shops" switch: ON = the request goes to the shop and you get a copy; OFF = only you get it and you tell the shop.',
            'Tap a booking: you can answer for the shop (✅ ❌ 💬) and write to the customer. In the customer app your messages are signed "Piramide 3.5".',
            'You always get an email for every request, answer and message. The "🛒 Bookings and chat" tile on the dashboard shows how many are waiting.',
            'The customer sees everything on piramide35.com → Town → Search your town → 🛒 Bookings.',
        ]],
        'fr' => ['Réservations et discussion (Max)', [
            'Toutes les réservations de tous les commerces, les plus récentes en haut. ⏳ = le commerce n\'a pas encore répondu.',
            'Interrupteur « E-mails aux commerces » : ACTIVÉS = la demande va au commerce et vous recevez une copie ; désactivés = vous seul la recevez.',
            'Touchez une réservation : vous pouvez répondre à la place du commerce (✅ ❌ 💬) et écrire au client. Dans l\'app du client vos messages sont signés « Piramide 3.5 ».',
            'Vous recevez toujours un e-mail pour chaque demande, réponse et message. La tuile « 🛒 Réservations » du tableau de bord montre combien attendent.',
            'Le client voit tout sur piramide35.com → Ville → Cherchez dans votre ville → 🛒 Réservations.',
        ]],
    ];

    /** Lingua dell'aiuto: ?lingua=, poi quella del telefono, poi italiano. */
    public static function lingua(Request $request): string
    {
        // La lingua la sceglie il middleware ImpostaLingua (?lingua=, account, cookie, browser) per tutto il sito.
        $l = app()->getLocale();

        // spagnolo, tedesco e le altre lingue straniere: l'aiuto in inglese
        return isset(self::LINGUE[$l]) ? $l : ($l === 'it' ? 'it' : 'en');
    }
}
