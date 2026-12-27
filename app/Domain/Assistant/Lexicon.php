<?php

namespace App\Domain\Assistant;

/**
 * The assistant's ear for the shop's other languages. The Turkish and
 * English words stand in the classes that use them (Assistant, Topics) and
 * are heard on every page; German, Dutch and French add their own here,
 * heard only on that language's pages, so a Dutch “kat” or a French
 * “chat” never answers a question asked in another language.
 *
 * The lists carry the names of the lists they join. A word matches as in
 * Topics::mentions(): at the start of a word, and whole when it has three
 * letters or fewer or ends with “$”. Customers also type without accents
 * and umlauts, so both spellings are listed where they differ.
 */
final class Lexicon
{
    /** @var array<string, array<string, list<string>>> language => list => words */
    private const WORDS = [
        'de' => [
            'person' => ['mitarbeiter', 'mensch$', 'menschen$', 'echte person', 'echter mensch', 'berater', 'kundenservice', 'kundendienst', 'live-chat', 'livechat', 'jemanden sprechen', 'mit jemandem'],
            'account' => ['meine bestellung', 'meiner bestellung', 'mein paket', 'mein päckchen', 'meine sendung', 'meine lieferung', 'meine rückgabe', 'meine rücksendung', 'meine erstattung', 'mein geld', 'meine rechnung', 'meine zahlung'],
            'shipment' => ['bestellung', 'paket', 'päckchen', 'sendung', 'lieferung', 'versand'],
            'whereabouts' => ['wo ist', 'wo bleibt', 'wann kommt', 'wann wird', 'nicht angekommen', 'noch nicht da', 'nicht erhalten', 'verspät', 'verspaet', 'status'],
            'return' => ['rückgabe', 'rueckgabe', 'zurückgeben', 'zurueckgeben', 'zurückschicken', 'zurücksenden', 'rücksendung', 'umtausch', 'erstattung', 'widerruf'],
            'gift' => ['geschenk', 'verschenken', 'schenken'],
            'greeting' => ['hallo', 'guten tag', 'guten morgen', 'guten abend', 'moin', 'servus', 'grüß'],
            'refund' => ['rückgabe', 'rücksendung', 'erstattung', 'mein geld'],
            'payment' => ['rechnung', 'zahlung'],
            'emergency' => ['verschluckt', 'geschluckt', 'verschlucken', 'ins auge', 'im auge', 'in die augen', 'vergift'],
        ],
        'nl' => [
            'person' => ['medewerker', 'mens$', 'echt persoon', 'echte persoon', 'echt mens', 'iemand spreken', 'met iemand', 'klantenservice', 'klantendienst', 'livechat', 'live-chat'],
            'account' => ['mijn bestelling', 'mijn pakket', 'mijn pakje', 'mijn zending', 'mijn levering', 'mijn retour', 'mijn terugbetaling', 'mijn geld', 'mijn factuur', 'mijn betaling'],
            'shipment' => ['bestelling', 'pakket', 'pakje', 'zending', 'levering', 'bezorging'],
            'whereabouts' => ['waar is', 'waar blijft', 'wanneer komt', 'wanneer wordt', 'niet aangekomen', 'nog niet binnen', 'niet ontvangen', 'te laat', 'vertraag', 'status'],
            'return' => ['retour', 'terugsturen', 'ruilen', 'omruilen', 'terugbetal', 'herroep'],
            'gift' => ['cadeau', 'kado', 'geschenk'],
            'greeting' => ['hallo', 'hoi$', 'goedendag', 'goedemorgen', 'goedemiddag', 'goedenavond'],
            'refund' => ['retour', 'terugbetal', 'mijn geld'],
            'payment' => ['factuur', 'betaling'],
            'emergency' => ['ingeslikt', 'inslikken', 'doorgeslikt', 'in mijn oog', 'in het oog', 'in de ogen', 'vergift'],
        ],
        'fr' => [
            'person' => ['conseiller', 'conseillère', 'humain', 'vraie personne', 'une personne', 'quelqu’un', "quelqu'un", 'service client', 'chat en direct', 'opérateur', 'operateur'],
            'account' => ['ma commande', 'mon colis', 'ma livraison', 'mon retour', 'mon remboursement', 'mon argent', 'ma facture', 'mon paiement'],
            'shipment' => ['commande', 'colis', 'livraison', 'envoi'],
            'whereabouts' => ['où est', 'ou est', 'où en est', 'ou en est', 'quand arrive', 'quand vais', 'quand sera', 'pas arrivé', 'pas arrive', 'pas reçu', 'pas recu', 'retard', 'statut', 'suivi'],
            'return' => ['retourner', 'retourne', 'un retour', 'le retour', 'les retours', 'retours', 'politique de retour', 'délai de retour', 'delai de retour', 'frais de retour', 'renvoyer', 'échang', 'echang', 'rembours', 'rétract', 'retract'],
            'gift' => ['cadeau', 'offrir'],
            'greeting' => ['bonjour', 'bonsoir', 'salut', 'coucou'],
            'refund' => ['retour', 'rembours', 'mon argent'],
            'payment' => ['facture', 'paiement'],
            'emergency' => ['avalé', 'avale', 'ingéré', 'ingere', 'dans l’œil', "dans l'œil", "dans l'oeil", 'dans les yeux', 'empoisonn', 'intoxi'],
        ],
    ];

    /**
     * Turkish and English words a language must not hear, because the same
     * letters say something else there: “Gift” is poison in German and
     * “giftig” is toxic in Dutch, “laten” and “Laterne” start like “late”,
     * “reeds” is Dutch for “already”, a French “présentation” typed without
     * its accent starts like “present”. Keyed like the lists and subjects.
     *
     * @var array<string, array<string, list<string>>> language => list or subject => words
     */
    private const UNHEARD = [
        'de' => ['gift' => ['gift'], 'whereabouts' => ['late']],
        'nl' => ['gift' => ['gift'], 'whereabouts' => ['late'], 'diffuser' => ['reed']],
        'fr' => ['gift' => ['present']],
    ];

    /**
     * Phrases that name a subject whatever else they contain: the French
     * “points de vente” are shops, not the points programme.
     *
     * @var array<string, array<string, string>> language => phrase => subject
     */
    private const PHRASES = [
        'fr' => ['point de vente' => 'stores', 'points de vente' => 'stores'],
    ];

    /**
     * The subjects of Topics (SUBJECTS, then BROAD) in the other languages:
     * the same groups in the same order, each group's words joining the
     * group there.
     *
     * @var array<string, array<string, list<list<string>>>> language => subject => groups of words
     */
    private const SUBJECTS = [
        'de' => [
            'damaged' => [['beschädigt', 'beschaedigt', 'kaputt', 'zerbrochen', 'gebrochen', 'gesprungen', 'artikel fehlt', 'produkt fehlt', 'fehlt ein', 'fehlender artikel', 'unvollständig', 'falsches produkt', 'falscher artikel', 'falsche ware', 'falsch geliefert']],
            'cancel' => [['stornier', 'storno', 'abbestell']],
            'abroad' => [['ausland', 'international', 'deutschland', 'österreich', 'oesterreich', 'schweiz', 'europa']],
            'delivery' => [['liefer', 'versand', 'bestellung', 'paket', 'zustellung'], ['wie lange', 'wie viele tage', 'wieviele tage', 'lieferzeit', 'dauert']],
            'fee' => [['versand', 'liefer', 'porto'], ['kosten', 'kostet', 'gebühr', 'gebuehr', 'kostenlos', 'gratis', 'preis', 'wie viel', 'wieviel', 'versandkosten', 'lieferkosten']],
            'card-balance' => [['geschenkkarte', 'gutscheinkarte', 'geschenkgutschein'], ['guthaben', 'restguthaben', 'saldo', 'übrig', 'restbetrag']],
            'wrapping' => [['geschenkverpackung', 'geschenkpapier', 'als geschenk verpack', 'einpacken', 'geschenknachricht', 'geschenknotiz', 'grußkarte', 'grusskarte']],
            'instalments' => [['raten', 'ratenzahlung', 'rate$']],
            'payment' => [['nachnahme', 'überweisung', 'ueberweisung', 'zahlungsart', 'zahlungsmethode', 'zahlungsmöglichkeit', 'wie kann ich bezahlen', 'wie kann ich zahlen', 'kreditkarte', 'paypal']],
            'invoice' => [['rechnung']],
            'points' => [['punkte', 'punkt$', 'treuepunkt', 'bonuspunkt']],
            'discount' => [['rabatt', 'gutschein', 'aktion', 'angebot$', 'angebote$', 'promo', 'reduziert']],
            'close-account' => [['konto', 'kundenkonto', 'mitgliedschaft'], ['lösch', 'loesch', 'schließ', 'schliess', 'kündig', 'kuendig', 'entfern']],
            'password' => [['passwort', 'kennwort']],
            'wholesale' => [['großhandel', 'grosshandel', 'wiederverkäufer', 'wiederverkaeufer', 'händler', 'haendler']],
            'corporate' => [['firmengeschenk', 'firmenkunde', 'geschäftskunde', 'unternehmen', 'b2b']],
            'stores' => [['geschäft$', 'geschäfte$', 'geschäften$', 'geschaeft$', 'ladengeschäft', 'laden$', 'verkaufsstelle', 'filiale', 'vor ort']],
            'contact' => [['öffnungszeit', 'oeffnungszeit', 'geschäftszeit', 'telefonnummer', 'erreichbar', 'kontakt']],
            'health' => [['schwanger', 'stillen', 'stillzeit', 'allerg', 'asthma', 'säugling', 'kleinkind'], ['verwend', 'benutz', 'nutzen', 'schäd', 'schaed', 'sicher', 'unbedenklich', 'darf', 'kann', 'raum', 'zimmer', 'geeignet']],
            'pets' => [['katze', 'kater$', 'hund$', 'hunde$', 'hunden$', 'haustier', 'vogel', 'vögel']],
            'tunnel' => [['tunnelbildung', 'rand schmilzt nicht', 'brennt ungleichmäßig', 'brennt nicht gleichmäßig', 'krater']],
            'soot' => [['ruß', 'russ$', 'rußt', 'schwarz', 'rauch', 'qualm'], ['kerze', 'glas', 'gefäß', 'gefaess', 'docht']],
            'flame' => [['flamme', 'docht ertrinkt', 'docht ertrunken'], ['klein', 'geht aus', 'ausgeht', 'erlischt', 'schwach']],
            'incense' => [['räucher', 'raeucher', 'weihrauch'], ['anzünd', 'anzuend', 'abbrenn', 'brenn', 'wie', 'lösch', 'loesch', 'rauch', 'minuten']],
            'spray' => [['raumspray', 'sprüh', 'sprueh'], ['wie', 'verwend', 'anwend', 'benutz', 'fleck', 'sprüh', 'sprueh', 'abstand', 'stoff', 'textil']],
            'diffuser' => [['diffusor', 'stäbchen', 'staebchen', 'duftstäbchen'], ['wechsel', 'tausch', 'dreh', 'wend', 'schwach', 'riecht nicht', 'duftet nicht', 'pflege', 'wie', 'hält', 'haelt', 'leer']],
            'refill' => [['nachfüll', 'nachfuell', 'leeres gefäß', 'leeres glas', 'leere flasche', 'leergut', 'recycling']],
            'candle' => [['kerze', 'docht'], ['pflege', 'anzünd', 'anzuend', 'erste mal', 'erstes mal', 'ersten mal', 'kürz', 'kuerz', 'schneid', 'verwend', 'benutz', 'lösch', 'loesch', 'auspust', 'ausmach']],
            'ingredients' => [['inhaltsstoff', 'inhalt', 'zutaten', 'phthalat', 'material', 'woraus', 'bestandteil', 'wachs', 'giftig', 'ungiftig', 'schadstoff']],
            'size' => [['quadratmeter', 'qm$', 'raumgröße', 'raumgroesse', 'welche größe', 'welche groesse', 'wie viel gramm', 'wieviel gramm']],
            'thanks' => [['danke', 'vielen dank', 'besten dank']],
            'rooms' => [['wohnzimmer', 'schlafzimmer', 'bad$', 'badezimmer', 'flur', 'diele', 'küche', 'kueche', 'arbeitszimmer', 'büro', 'buero']],
            'price' => [['preis', 'günstig', 'guenstig', 'billig', 'was kostet', 'wie viel kostet', 'wieviel kostet']],
            'scent' => [['duft', 'düfte', 'geruch', 'riech']],
        ],
        'nl' => [
            'damaged' => [['beschadigd', 'kapot', 'gebroken', 'gebarsten', 'barst', 'ontbreek', 'onvolledig', 'verkeerd product', 'verkeerde product', 'verkeerd artikel', 'verkeerde artikel']],
            'cancel' => [['annuler', 'afzeggen']],
            'abroad' => [['buitenland', 'internationaal', 'nederland', 'belgië', 'belgie', 'europa']],
            'delivery' => [['lever', 'bezorg', 'verzend', 'bestelling', 'pakket'], ['hoe lang', 'hoeveel dagen', 'levertijd', 'duurt']],
            'fee' => [['verzend', 'bezorg', 'lever'], ['kosten', 'kost$', 'gratis', 'prijs', 'tarief', 'verzendkosten', 'bezorgkosten', 'hoeveel']],
            'card-balance' => [['cadeaukaart', 'cadeaubon', 'giftcard'], ['saldo', 'tegoed', 'resterend', 'over$']],
            'wrapping' => [['cadeauverpakking', 'cadeaupapier', 'inpakken', 'cadeaubericht', 'cadeaunotitie', 'wenskaart', 'kaartje']],
            'instalments' => [['in termijnen', 'termijnbetaling', 'gespreid betalen', 'in delen']],
            'payment' => [['onder rembours', 'overschrijving', 'overboeking', 'betaalmethode', 'betaalwijze', 'hoe kan ik betalen', 'creditcard', 'ideal$', 'paypal']],
            'invoice' => [['factuur']],
            'points' => [['punten', 'spaarpunt']],
            'discount' => [['korting', 'actie$', 'acties$', 'aanbieding', 'promo', 'uitverkoop']],
            'close-account' => [['lidmaatschap', 'profiel'], ['verwijder', 'opzeg', 'sluit', 'afsluit', 'wissen']],
            'password' => [['wachtwoord']],
            'wholesale' => [['groothandel', 'wederverkoper', 'retailer']],
            'corporate' => [['relatiegeschenk', 'zakelijk', 'bedrijf', 'b2b']],
            'stores' => [['winkel$', 'winkels$', 'verkooppunt', 'fysieke winkel']],
            'contact' => [['openingstijd', 'openingsuren', 'telefoonnummer', 'bereikbaar']],
            'health' => [['zwanger', 'borstvoeding', 'allerg', 'astma'], ['gebruik', 'schadelijk', 'veilig', 'mag$', 'kan$', 'kamer', 'geschikt']],
            'pets' => [['kat$', 'katten', 'hond$', 'honden$', 'huisdier', 'vogel', 'dieren']],
            'tunnel' => [['tunnelvorming', 'rand smelt niet', 'brandt ongelijk', 'brandt niet gelijkmatig', 'krater']],
            'soot' => [['roet', 'zwart', 'rook', 'walm'], ['kaars', 'pot$', 'glas', 'lont']],
            'flame' => [['vlam', 'lont verdrinkt'], ['klein', 'gaat uit', 'dooft', 'zwak']],
            'incense' => [['wierook'], ['aanstek', 'brand', 'hoe', 'dov', 'doof', 'rook', 'minuten']],
            'spray' => [['roomspray', 'huisparfum'], ['hoe', 'gebruik', 'vlek', 'spuit', 'afstand', 'stof$', 'textiel']],
            'diffuser' => [['geurstok', 'stokjes'], ['vervang', 'wissel', 'draai', 'omdraai', 'zwak', 'ruikt niet', 'geurt niet', 'onderhoud', 'hoe', 'hoeveel', 'gaat mee', 'leeg']],
            'refill' => [['navul', 'hervul', 'lege pot', 'leeg glas', 'lege fles', 'recycl']],
            'candle' => [['kaars', 'lont'], ['onderhoud', 'verzorg', 'aanstek', 'eerste keer', 'inkort', 'knip', 'gebruik', 'dov', 'doof', 'uitblaz']],
            'ingredients' => [['ingrediënt', 'inhoud', 'ftalaat', 'ftalaten', 'materiaal', 'waarvan gemaakt', 'bestanddelen', 'giftig', 'schadelijke stof']],
            'size' => [['vierkante meter', 'kamergrootte', 'welke maat', 'welk formaat', 'hoeveel gram']],
            'thanks' => [['dank', 'bedankt']],
            'rooms' => [['woonkamer', 'slaapkamer', 'badkamer', 'hal$', 'gang$', 'keuken', 'werkkamer', 'kantoor']],
            'price' => [['prijs', 'goedkoop', 'voordelig', 'wat kost', 'hoeveel kost']],
            'scent' => [['geur', 'ruik']],
        ],
        'fr' => [
            'damaged' => [['endommagé', 'endommage', 'abîmé', 'abime', 'cassé', 'casse', 'fissuré', 'fissure', 'brisé', 'manquant', 'il manque', 'incomplet', 'mauvais produit', 'mauvais article']],
            'cancel' => [['annuler', 'annulation', 'annule']],
            'abroad' => [['étranger', 'etranger', 'france', 'belgique', 'suisse', 'europe']],
            'delivery' => [['livr', 'expédi', 'expedi', 'commande', 'colis'], ['combien de temps', 'combien de jours', 'délai', 'delai', 'sous combien']],
            'fee' => [['livraison', 'expédition', 'expedition', 'envoi', 'port$'], ['frais', 'coût', 'cout', 'coûte', 'coute', 'gratuit', 'offert', 'prix', 'tarif', 'combien']],
            'card-balance' => [['carte cadeau', 'carte-cadeau'], ['solde', 'reste', 'restant']],
            'wrapping' => [['emballage cadeau', 'paquet cadeau', 'papier cadeau', 'message cadeau', 'note cadeau', 'carte message', 'emballer']],
            'instalments' => [['mensualité', 'mensualite', 'plusieurs fois', 'échelonn', 'echelonn']],
            'payment' => [['contre remboursement', 'virement', 'mode de paiement', 'moyen de paiement', 'moyens de paiement', 'comment payer', 'carte bancaire', 'carte de crédit', 'carte de credit', 'paypal']],
            'invoice' => [['facture']],
            'points' => [['fidélité', 'fidelite', 'mes points', 'programme de points', 'gagner des points', 'combien de points', 'utiliser mes points']],
            'discount' => [['réduction', 'reduction', 'remise', 'code promo', 'promo', 'offre$', 'offres$', 'soldes']],
            'close-account' => [['compte', 'adhésion', 'adhesion'], ['supprim', 'ferm', 'clôtur', 'clotur', 'résili', 'resili', 'effac']],
            'password' => [['mot de passe']],
            'wholesale' => [['vente en gros', 'en gros', 'grossiste', 'revendeur']],
            'corporate' => [['cadeaux d’entreprise', "cadeaux d'entreprise", 'cadeau d’entreprise', "cadeau d'entreprise", 'entreprise', 'professionnel', 'b2b']],
            'stores' => [['boutique', 'magasin', 'point de vente', 'points de vente']],
            'contact' => [['horaires', 'heures d’ouverture', "heures d'ouverture", 'numéro de téléphone', 'numero de telephone', 'joindre']],
            'health' => [['enceinte', 'grossesse', 'allait', 'allerg', 'asthme', 'bébé', 'bebe', 'nourrisson'], ['utilis', 'danger', 'nocif', 'sûr', 'sans risque', 'peut', 'puis', 'pièce', 'piece', 'chambre', 'adapté', 'convient']],
            'pets' => [['mon chat', 'mes chats', 'un chat', 'des chats', 'les chats', 'chaton', 'chien', 'animal', 'animaux', 'oiseau']],
            'tunnel' => [['bord ne fond pas', 'bords ne fondent pas', 'brûle mal', 'brule mal', 'cratère', 'cratere', 'se creuse']],
            'soot' => [['suie', 'noirci', 'noir$', 'fumée', 'fumee', 'fume$'], ['bougie', 'pot$', 'verre', 'bocal', 'mèche', 'meche']],
            'flame' => [['flamme', 'mèche noyée', 'meche noyee'], ['petite', 'faible', 'éteint', 'eteint']],
            'incense' => [['encens'], ['allum', 'brûl', 'brul', 'comment', 'éteind', 'eteind', 'fumée', 'fumee', 'minutes']],
            'spray' => [['vaporisateur', 'brume'], ['comment', 'utilis', 'tache', 'vaporis', 'pulvéris', 'pulveris', 'distance', 'tissu']],
            'diffuser' => [['diffuseur', 'bâtonnet', 'batonnet', 'tige'], ['chang', 'remplac', 'retourn', 'tourn', 'faible', 'ne sent', 'entretien', 'comment', 'combien', 'dure', 'durée', 'vide']],
            'refill' => [['recharge', 'remplissage', 'pot vide', 'flacon vide', 'bocal vide', 'recycl']],
            'candle' => [['bougie', 'mèche', 'meche'], ['entretien', 'entreten', 'allum', 'première fois', 'premiere fois', 'premier allumage', 'coup', 'taill', 'utilis', 'éteind', 'eteind', 'souffl']],
            'ingredients' => [['ingrédient', 'composition', 'végan', 'phtalate', 'matière', 'matiere', 'composé', 'cire']],
            'size' => [['mètre carré', 'metre carre', 'mètres carrés', 'metres carres', 'taille de la pièce', 'quelle taille', 'quel format', 'combien de grammes']],
            'thanks' => [['merci']],
            'rooms' => [['salon', 'séjour', 'sejour', 'chambre', 'salle de bain', 'entrée', 'entree', 'cuisine', 'bureau']],
            'price' => [['prix', 'pas cher', 'moins cher', 'combien coûte', 'combien coute', 'tarif']],
            'scent' => [['senteur', 'parfum', 'odeur', 'fragrance']],
        ],
    ];

    /**
     * A list as the page's language hears it: without the words that mean
     * something else there, with the language's own.
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    public static function with(string $list, array $words): array
    {
        $locale = app()->getLocale();

        return [...self::heard($locale, $list, $words), ...(self::WORDS[$locale][$list] ?? [])];
    }

    /**
     * A subject's groups as the page's language hears them, the language's
     * own words joining each group.
     *
     * @param  list<list<string>>  $groups
     * @return list<list<string>>
     */
    public static function subject(string $subject, array $groups): array
    {
        $locale = app()->getLocale();
        $groups = array_map(fn (array $words): array => self::heard($locale, $subject, $words), $groups);

        foreach (self::SUBJECTS[$locale][$subject] ?? [] as $place => $words) {
            $groups[$place] = [...($groups[$place] ?? []), ...$words];
        }

        return $groups;
    }

    /** The subject a phrase of the page's language names outright, or null. */
    public static function phrase(string $lower): ?string
    {
        foreach (self::PHRASES[app()->getLocale()] ?? [] as $phrase => $subject) {
            if (Topics::mentions($lower, [$phrase])) {
                return $subject;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $words
     * @return list<string>
     */
    private static function heard(string $locale, string $name, array $words): array
    {
        $unheard = self::UNHEARD[$locale][$name] ?? [];

        return $unheard === [] ? $words : array_values(array_diff($words, $unheard));
    }
}
