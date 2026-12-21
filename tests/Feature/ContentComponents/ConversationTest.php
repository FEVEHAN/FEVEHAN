<?php

namespace Tests\Feature\ContentComponents;

use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class ConversationTest extends ContentComponentTestCase
{
    public function test_the_thread_is_a_log_of_messages_with_the_typing_line(): void
    {
        $badge = $this->render('<x-badge variant="outline" class="message__tag" title="Yapay zekâ">YZ</x-badge>');

        $html = $this->render('<x-conversation :messages="$messages" typing="Selin yazıyor" label="Asistan ve temsilci ile konuşma" />', ['messages' => [
            ['who' => 'customer', 'author' => 'Elif Kaya', 'time' => '14:01', 'body' => 'Küçük banyo için hangi koku?'],
            ['role' => 'ai', 'author' => 'Alışveriş Asistanı', 'time' => '14:02', 'content' => new HtmlString('<p>Kuru Gül öneririm.</p><ul><li>Difüzör</li></ul>')],
            ['who' => 'system', 'body' => 'Temsilciye aktarıldınız.'],
        ]]);

        $this->assertSame(
            '<div class="thread" role="log" aria-label="Asistan ve temsilci ile konuşma"><ol class="thread__list" role="list">'
            .'<li class="message message--customer"><span class="avatar" aria-hidden="true">EK</span><div class="message__bubble"><p class="message__meta"><span class="message__author">Elif Kaya</span><time class="message__time">14:01</time></p><div class="message__body"><p>Küçük banyo için hangi koku?</p></div></div></li>'
            .'<li class="message message--ai"><span class="avatar" aria-hidden="true">YZ</span><div class="message__bubble"><p class="message__meta"><span class="message__author">Alışveriş Asistanı</span> '.$badge.'<time class="message__time">14:02</time></p><div class="message__body"><p>Kuru Gül öneririm.</p><ul><li>Difüzör</li></ul></div></div></li>'
            .'<li class="message message--system"><p>Temsilciye aktarıldınız.</p></li>'
            .'<li class="message message--typing" aria-hidden="true"><span class="message__dots"><i></i><i></i><i></i></span><span class="message__typing">Selin yazıyor</span></li>'
            .'</ol></div>',
            $html,
        );
    }

    public function test_the_thread_has_a_default_name_and_takes_streamed_rows(): void
    {
        $html = $this->render('<x-conversation><x-message who="agent" author="Selin Demir" :time="$at">Hemen bakıyorum.</x-message></x-conversation>', [
            'at' => Carbon::parse('2026-12-18 10:45'),
        ]);

        $this->assertSame(
            '<div class="thread" role="log" aria-label="Konuşma"><ol class="thread__list" role="list">'
            .'<li class="message message--agent"><span class="avatar" aria-hidden="true">SD</span><div class="message__bubble"><p class="message__meta"><span class="message__author">Selin Demir</span><time class="message__time">10:45</time></p><div class="message__body"><p>Hemen bakıyorum.</p></div></div></li>'
            .'</ol></div>',
            $html,
        );
    }

    public function test_message_text_is_escaped(): void
    {
        $this->assertStringContainsString(
            '<div class="message__body"><p>&lt;script&gt;alert(1)&lt;/script&gt;</p></div>',
            $this->render('<x-conversation :messages="[[\'who\' => \'customer\', \'author\' => \'Ali\', \'time\' => \'09:00\', \'body\' => \'<script>alert(1)</script>\']]" />'),
        );
    }

    public function test_the_composer_posts_with_suggestions_and_a_labelled_field(): void
    {
        $button = $this->render('<x-button variant="primary" type="submit" icon-start="arrow-right">Gönder</x-button>');

        $html = $this->render('<x-composer id="as-input" action="/asistan" placeholder="Sorunuzu yazın" :suggestions="[\'Kargo ne zaman gelir?\']" wire:submit="send" />');

        $this->assertMatchesRegularExpression('~^<form class="composer" wire:submit="send" action="/asistan" method="post" data-composer><input type="hidden" name="_token" value="[^"]*" autocomplete="off">~', $html);
        $this->assertStringEndsWith(
            '<ul class="chip-list composer__suggestions" role="list" aria-label="Örnek sorular"><li><button class="chip" type="submit" name="suggestion" value="Kargo ne zaman gelir?" formnovalidate>Kargo ne zaman gelir?</button></li></ul>'
            .'<div class="composer__row"><label class="visually-hidden" for="as-input">Mesajınız</label><textarea class="textarea composer__input" id="as-input" name="message" rows="1" maxlength="1000" placeholder="Sorunuzu yazın" required></textarea>'.$button.'</div></form>',
            $html,
        );
        $this->assertStringNotContainsString('composer__suggestions', $this->render('<x-composer id="c" action="/m" placeholder="Mesaj" />'));
    }

    public function test_the_composer_slot_follows_the_thread(): void
    {
        $html = $this->render('<x-conversation><x-slot:composer><x-composer id="m" action="/m" placeholder="Mesaj" /></x-slot:composer></x-conversation>');

        $this->assertStringStartsWith('<div class="thread" role="log" aria-label="Konuşma"><ol class="thread__list" role="list"></ol></div><form class="composer"', $html);
    }
}
