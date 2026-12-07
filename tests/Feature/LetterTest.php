<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Letter;
use App\Models\Prisoner;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class LetterTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Prisoner $prisoner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = Institution::create(['name' => 'Учреждение 48', 'city' => 'Караганда', 'is_active' => true]);
        $this->prisoner = Prisoner::create(['full_name' => 'Абашкин Александр Александрович', 'institution_id' => $this->institution->id,
            'condition' => 'ordinary', 'parcel_code' => strtoupper(Str::random(24))]);
    }

    private function form(array $over = []): array
    {
        return $over + ['institution_id' => $this->institution->id, 'prisoner_name' => 'абашкин александр александрович',
            'sender_name' => 'Абашкина Мария', 'sender_phone' => '+7 705 621 8748', 'body' => "Здравствуй, сынок!\nУ нас всё хорошо.", 'rules' => '1'];
    }

    private function images(int $n, string $prefix = 'p'): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image($prefix.$i.'.jpg', 300, 400), range(1, $n));
    }

    public function test_price_formula_by_sheets_and_photos(): void
    {
        $this->assertSame(['sheets' => 1, 'photos' => 0, 'sheet_minor' => 30000, 'photo_minor' => 0, 'send_minor' => 50000, 'total_minor' => 80000],
            Letter::quote(10, 0));
        $this->assertSame(110000, Letter::quote(3000, 2)['total_minor']);
        $this->assertSame(80000, Letter::quote(0, 2)['total_minor']);   // только 2 фото письма
        $this->assertSame(2, Letter::quote(3001, 0)['sheets']);
        $this->assertSame(0, Letter::quote(0, 0)['sheets']);

        // Письмо от родственника: страница рукописного письма = лист (300 ₸), а не фото (150 ₸).
        $this->assertSame(['sheets' => 2, 'photos' => 0, 'sheet_minor' => 60000, 'photo_minor' => 0, 'send_minor' => 50000, 'total_minor' => 110000],
            Letter::quoteFromRelative(0, 2, 0));
        $this->assertSame(3 * 30000 + 15000 + 50000, Letter::quoteFromRelative(10, 2, 1)['total_minor']); // 1 лист текста + 2 страницы + 1 фото

        Setting::put(Setting::LETTER_SHEET, '400');
        Setting::put(Setting::LETTER_CHARS_PER_SHEET, '1000');
        $this->assertSame(3 * 40000 + 50000, Letter::quote(2500, 0)['total_minor']);
    }

    public function test_letter_needs_text_or_letter_photos_and_at_most_five_photos(): void
    {
        $this->post('/letters', $this->form(['body' => '   ']))->assertSessionHasErrors(['body' => 'Напишите текст или приложите фото письма.']);
        // Одни «фото для близкого» без письма — тоже нельзя.
        $this->post('/letters', $this->form(['body' => '', 'photos' => $this->images(1)]))->assertSessionHasErrors('body');
        $this->post('/letters', $this->form(['photos' => $this->images(6)]))->assertSessionHasErrors('photos');
        $this->post('/letters', $this->form(['pages' => $this->images(3), 'photos' => $this->images(3, 'f')]))->assertSessionHasErrors('photos');
        $this->post('/letters', $this->form(['pages' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]]))->assertSessionHasErrors('pages.0');
        $this->post('/letters', $this->form(['body' => str_repeat('а', 3000 * Letter::MAX_SHEETS + 1)]))->assertSessionHasErrors('body');
        $this->post('/letters', $this->form(['rules' => null]))->assertSessionHasErrors('rules');
        $this->post('/letters', $this->form(['prisoner_name' => 'Нет Такого Человека']))->assertSessionHasErrors('prisoner_name');
        $this->assertSame(0, Letter::count());

        // Только фото рукописного письма, без текста: 2 страницы × 300 + 500 = 1 100 ₸.
        $this->post('/letters', $this->form(['body' => '', 'pages' => $this->images(2)]))->assertRedirect('/letters')->assertSessionHas('letter.price', 1100);
        $letter = Letter::firstOrFail();
        $this->assertSame(['', 2, 0, 110000], [$letter->body, $letter->sheets, $letter->photos_count, $letter->price_minor]);
        $this->assertSame(['letter_page', 'letter_page'], $letter->photos()->orderBy('id')->pluck('kind')->all());
    }

    public function test_relative_writes_a_mixed_letter_and_staff_sets_prices_pays_prints_and_delivers(): void
    {
        $this->get('/shop')->assertOk()->assertSee('Написать письмо');
        $this->get('/letters')->assertOk()->assertSee('800 ₸')->assertSee('Фото рукописного письма')->assertSee('Фото для близкого');
        $this->get('/letters?institution_id='.$this->institution->id.'&prisoner_name='.rawurlencode('Абашкин'))->assertOk()
            ->assertSee('value="Абашкин"', false)->assertSee('value="'.$this->institution->id.'" selected', false);

        // Текст (1 лист) + 2 страницы письма + 2 фото: 3 × 300 + 2 × 150 + 500 = 1 700 ₸.
        $this->post('/letters', $this->form(['pages' => $this->images(2), 'photos' => [UploadedFile::fake()->image('family.png', 400, 300), UploadedFile::fake()->image('cat.jpg', 300, 300)]]))
            ->assertRedirect('/letters')->assertSessionHas('letter.number', 'П-'.Letter::first()->id);
        $letter = Letter::firstOrFail();
        $this->assertSame([$this->prisoner->id, 3, 2, 170000, 'new'], [$letter->prisoner_id, $letter->sheets, $letter->photos_count, $letter->price_minor, $letter->status]);
        $this->assertSame(['letter_page', 'letter_page', 'photo', 'photo'], $letter->photos()->orderBy('id')->pluck('kind')->all());

        // Сотрудник: пять настроек в админке, цена созданного письма не меняется.
        $this->get('/admin/letters')->assertRedirect('/admin/login');
        $this->patch('/admin/letters/price', ['sheet' => 1])->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create());
        $this->patch('/admin/letters/price', ['sheet' => 350, 'photo' => 200, 'send' => 600, 'max_photos' => 11, 'chars_per_sheet' => 2000])->assertSessionHasErrors('max_photos');
        $this->patch('/admin/letters/price', ['sheet' => -1, 'photo' => 200, 'send' => 600, 'max_photos' => 5, 'chars_per_sheet' => 2000])->assertSessionHasErrors('sheet');
        $this->patch('/admin/letters/price', ['sheet' => 350, 'photo' => 200, 'send' => 600, 'max_photos' => 3, 'chars_per_sheet' => 2000])->assertSessionHasNoErrors();
        $this->assertSame(['sheet' => 350, 'photo' => 200, 'send' => 600, 'max_photos' => 3, 'chars_per_sheet' => 2000], Setting::letterRules());
        $this->assertSame(170000, $letter->fresh()->price_minor);
        $this->get('/admin/letters')->assertOk()->assertSee('П-'.$letter->id)->assertSee('Абашкина Мария')
            ->assertSee('name="sheet"', false)->assertSee('value="350"', false)->assertSee('Листов: 3 · фото: 2');

        $this->get('/admin/letters/'.$letter->id.'/print')->assertStatus(409);
        $this->post('/admin/letters/'.$letter->id.'/pay', ['payment_reference' => 'kaspi-55', 'payment_verified' => '1'])->assertSessionHasNoErrors();
        $this->post('/admin/letters/'.$letter->id.'/pay', ['payment_reference' => 'kaspi-55', 'payment_verified' => '1'])->assertStatus(409);
        // Печать: сначала текст, потом страницы письма, потом фото.
        $this->get('/admin/letters/'.$letter->id.'/print')->assertOk()
            ->assertSeeInOrder(['Абашкин Александр Александрович', 'Здравствуй, сынок!', 'страница письма 1 из 2', 'страница письма 2 из 2', 'data:image/png;base64,'], false);
        $this->post('/admin/letters/'.$letter->id.'/printed')->assertSessionHasNoErrors();
        $this->post('/admin/letters/'.$letter->id.'/delivered')->assertSessionHasNoErrors();
        $this->assertSame('delivered', $letter->fresh()->status);

        // Новые цены и новый максимум фото — для новых писем.
        $this->post('/letters', $this->form(['photos' => $this->images(4)]))->assertSessionHasErrors('photos');
        $this->post('/letters', $this->form(['body' => str_repeat('я', 2001)]))->assertRedirect('/letters');
        $second = Letter::latest('id')->firstOrFail();
        $this->assertSame([2, 2 * 35000 + 60000], [$second->sheets, $second->price_minor]);
        $this->post('/admin/letters/'.$second->id.'/pay', ['payment_reference' => 'KASPI-55', 'payment_verified' => '1'])->assertSessionHasErrors('payment_reference');
        $this->post('/admin/letters/'.$second->id.'/reject', ['reason' => 'Оплата не поступила'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $second->fresh()->status);
    }
}
