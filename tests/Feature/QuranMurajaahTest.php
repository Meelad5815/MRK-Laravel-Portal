<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class QuranMurajaahTest extends TestCase
{
    public function test_murajaah_page_uses_online_browser_speech_recognition_controls(): void
    {
        $this->get('/quran/murajaah')
            ->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(self), geolocation=()')
            ->assertSee('<html lang="ur" dir="ltr">', false)
            ->assertSee('حفظِ قرآن — آن لائن دہرائی')
            ->assertSee('recognitionLanguage')
            ->assertSee('ar-SA')
            ->assertSee('ur-PK')
            ->assertSee('en-US')
            ->assertSee('Speech Recognition')
            ->assertSee('js/quran-murajaah.js')
            ->assertDontSee('آف لائن ماڈل لوڈ کریں')
            ->assertDontSee('مائیک کی آواز فون کے براؤزر میں مقامی طور پر پروسیس ہوتی ہے');
    }

    public function test_homepage_uses_left_to_right_document_direction_with_local_urdu_content(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="ur" dir="ltr">', false)
            ->assertSee('class="mrk-local"', false)
            ->assertSee('چک نمبر 58/15-L');
    }
}
