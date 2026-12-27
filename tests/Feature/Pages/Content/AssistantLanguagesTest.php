<?php

namespace Tests\Feature\Pages\Content;

use App\Domain\Assistant\Assistant;
use App\Domain\Assistant\Topics;
use App\Support\Localization\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The assistant hears German, Dutch and French questions in their own
 * words (Lexicon), on that language's pages only, and is not misled by a
 * Turkish or English word that means something else there.
 */
class AssistantLanguagesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string, 2: ?string}> */
    public static function questions(): array
    {
        return [
            'de: shipping abroad' => ['de', 'Liefern Sie auch nach Deutschland?', 'abroad'],
            'de: delivery time' => ['de', 'Wie lange dauert die Lieferung?', 'delivery'],
            'de: shipping fee' => ['de', 'Was kostet der Versand?', 'fee'],
            'de: instalments' => ['de', 'Kann ich in Raten zahlen?', 'instalments'],
            'de: password' => ['de', 'Ich habe mein Passwort vergessen', 'password'],
            'de: damaged' => ['de', 'Die Kerze kam beschädigt an', 'damaged'],
            'de: health before candle care' => ['de', 'Darf ich die Kerze verwenden, wenn ich schwanger bin?', 'health'],
            'de: pets' => ['de', 'Ist das für Katzen unbedenklich?', 'pets'],
            'de: candle care' => ['de', 'Wie pflege ich den Docht der Kerze?', 'candle'],
            'de: opening hours are not a shop' => ['de', 'Wie sind Ihre Geschäftszeiten?', 'contact'],
            'de: toxic is not a gift' => ['de', 'Ist die Kerze giftig?', 'ingredients'],
            'de: hundred is not a dog' => ['de', 'Hundert Stück oder mehr?', null],
            'de: thanks' => ['de', 'Vielen Dank!', 'thanks'],
            'nl: shipping abroad' => ['nl', 'Verzenden jullie ook naar Nederland?', 'abroad'],
            'nl: delivery time' => ['nl', 'Hoe lang duurt de levering?', 'delivery'],
            'nl: shipping fee' => ['nl', 'Wat zijn de verzendkosten?', 'fee'],
            'nl: password' => ['nl', 'Ik ben mijn wachtwoord vergeten', 'password'],
            'nl: pets' => ['nl', 'Is het veilig voor mijn kat?', 'pets'],
            'nl: incense' => ['nl', 'Hoe gebruik ik wierook?', 'incense'],
            'nl: a cart is not a shop' => ['nl', 'Mijn winkelwagen is leeg', null],
            'nl: already is not a reed' => ['nl', 'Hoe pas ik mijn reeds gekozen adres aan?', null],
            'nl: a return period is not an instalment' => ['nl', 'Binnen welke termijn mag dat?', null],
            'nl: thanks' => ['nl', 'Bedankt!', 'thanks'],
            'fr: shipping abroad' => ['fr', 'Livrez-vous en France ?', 'abroad'],
            'fr: delivery time' => ['fr', 'Combien de temps prend la livraison ?', 'delivery'],
            'fr: shipping fee' => ['fr', 'Combien coûte la livraison ?', 'fee'],
            'fr: shops are not points' => ['fr', 'Où sont vos points de vente ?', 'stores'],
            'fr: points' => ['fr', 'Comment utiliser mes points ?', 'points'],
            'fr: password without accents' => ['fr', 'J’ai oublie mon mot de passe', 'password'],
            'fr: pets' => ['fr', 'Est-ce dangereux pour mon chat ?', 'pets'],
            'fr: candle care' => ['fr', 'Comment entretenir la mèche de ma bougie ?', 'candle'],
            'fr: thanks' => ['fr', 'Merci beaucoup', 'thanks'],
            'tr: a Dutch word is not heard on a Turkish page' => ['tr', 'Kaç kat boya gerekir?', null],
            'en: a French word is not heard on an English page' => ['en', 'Can we chat?', null],
        ];
    }

    #[DataProvider('questions')]
    public function test_a_question_is_heard_in_the_words_of_its_language(string $locale, string $question, ?string $subject): void
    {
        $this->assertSame($subject, Locales::in($locale, fn (): ?string => Topics::subject(mb_strtolower($question))));
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function handovers(): array
    {
        return [
            'de: the word the answers name' => ['de', 'Mitarbeiter', 'other'],
            'de: a person' => ['de', 'Ich möchte mit einem Menschen sprechen', 'other'],
            'de: my order' => ['de', 'Wo ist meine Bestellung?', 'order'],
            'de: a parcel that is late' => ['de', 'Das Paket ist noch nicht da', 'order'],
            'de: my refund' => ['de', 'Wann kommt meine Erstattung?', 'return'],
            'nl: the word the answers name' => ['nl', 'medewerker', 'other'],
            'nl: my order' => ['nl', 'Waar blijft mijn bestelling?', 'order'],
            'nl: my invoice' => ['nl', 'Ik zoek mijn factuur', 'payment'],
            'fr: the word the answers name' => ['fr', 'conseiller', 'other'],
            'fr: my parcel' => ['fr', 'Où est mon colis ?', 'order'],
            'fr: my refund' => ['fr', 'Je n’ai pas reçu mon remboursement', 'return'],
        ];
    }

    #[DataProvider('handovers')]
    public function test_a_question_for_the_team_is_handed_over_in_every_language(string $locale, string $question, string $topic): void
    {
        $reply = Locales::in($locale, fn () => app(Assistant::class)->answer($question, null));

        $this->assertTrue($reply->handover);
        $this->assertSame($topic, $reply->topic);
    }

    public function test_a_word_that_means_something_else_in_the_language_is_not_heard(): void
    {
        /* “laten” starts like “late”: asking to have an order delivered elsewhere is not asking where it is. */
        $reply = Locales::in('nl', fn () => app(Assistant::class)->answer('Kan ik een bestelling bij de buren laten bezorgen?', null));

        $this->assertFalse($reply->handover);

        /* In English the same letters still ask where the parcel is. */
        $reply = Locales::in('en', fn () => app(Assistant::class)->answer('My parcel is late', null));

        $this->assertTrue($reply->handover);
    }

    public function test_an_emergency_is_answered_first_in_every_language(): void
    {
        foreach (['de' => 'Mein Kind hat Duftöl verschluckt', 'nl' => 'Mijn kind heeft geurolie ingeslikt', 'fr' => 'Mon enfant a avalé de l’huile parfumée'] as $locale => $question) {
            $this->assertNotNull(Locales::in($locale, fn () => Topics::emergency(mb_strtolower($question))), $locale);
        }
    }
}
