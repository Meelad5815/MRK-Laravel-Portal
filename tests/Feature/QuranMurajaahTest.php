<?php

namespace Tests\Feature;

use Tests\TestCase;

class QuranMurajaahTest extends TestCase
{
    public function test_murajaah_page_uses_online_browser_speech_recognition_controls(): void
    {
        $this->get('/quran/murajaah')
            ->assertOk()
            ->assertSee('حفظِ قرآن — آن لائن دہرائی')
            ->assertSee('recognitionLanguage')
            ->assertSee('ar-SA')
            ->assertSee('ur-PK')
            ->assertSee('en-US')
            ->assertSee('Speech Recognition')
            ->assertSee('js/quran-murajaah-offline.js')
            ->assertDontSee('آف لائن ماڈل لوڈ کریں')
            ->assertDontSee('مائیک کی آواز فون کے براؤزر میں مقامی طور پر پروسیس ہوتی ہے');
    }
}
