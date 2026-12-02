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

    public function test_relative_writes_a_letter_with_photos_and_staff_pays_prints_and_delivers(): void
    {
        $this->get('/shop')->assertOk()->assertSee('Написать письмо');
        $this->get('/letters')->assertOk()->assertSee('500 ₸')->assertSee('Правила');

        $this->post('/letters', $this->form(['rules' => null]))->assertSessionHasErrors('rules');
        $this->post('/letters', $this->form(['prisoner_name' => 'Нет Такого Человека']))->assertSessionHasErrors('prisoner_name');
        $this->post('/letters', $this->form(['body' => str_repeat('а', Letter::MAX_CHARS + 1)]))->assertSessionHasErrors('body');
        $three = [UploadedFile::fake()->image('1.jpg'), UploadedFile::fake()->image('2.jpg'), UploadedFile::fake()->image('3.jpg')];
        $this->post('/letters', $this->form(['photos' => $three]))->assertSessionHasErrors('photos');
        $this->post('/letters', $this->form(['photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]]))->assertSessionHasErrors('photos.0');
        $this->assertSame(0, Letter::count());

        $photos = [UploadedFile::fake()->image('1.jpg', 400, 300), UploadedFile::fake()->image('2.png', 300, 400)];
        $this->post('/letters', $this->form(['photos' => $photos]))->assertRedirect('/letters')->assertSessionHas('letter.number', 'П-'.Letter::first()->id);
        $letter = Letter::firstOrFail();
        $this->assertSame([$this->prisoner->id, 50000, 'new', 2], [$letter->prisoner_id, $letter->price_minor, $letter->status, $letter->photos()->count()]);

        // Сотрудник: цена меняется в админке, оплата → печать → передача.
        $this->get('/admin/letters')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create());
        $this->patch('/admin/letters/price', ['price' => 700])->assertSessionHasNoErrors();
        $this->assertSame(700, Setting::letterPriceTenge());
        $this->assertSame(50000, $letter->fresh()->price_minor);
        $this->get('/admin/letters')->assertOk()->assertSee('П-'.$letter->id)->assertSee('Абашкина Мария')->assertSee('value="700"', false);
        $this->get('/admin/letters/'.$letter->id.'/print')->assertStatus(409);
        $this->post('/admin/letters/'.$letter->id.'/pay', ['payment_reference' => 'kaspi-55', 'payment_verified' => '1'])->assertSessionHasNoErrors();
        $this->post('/admin/letters/'.$letter->id.'/pay', ['payment_reference' => 'kaspi-55', 'payment_verified' => '1'])->assertStatus(409);
        $this->get('/admin/letters/'.$letter->id.'/print')->assertOk()->assertSee('Абашкин Александр Александрович')
            ->assertSee('Здравствуй, сынок!')->assertSee('data:image/jpeg;base64,', false)->assertSee('data:image/png;base64,', false);
        $this->post('/admin/letters/'.$letter->id.'/printed')->assertSessionHasNoErrors();
        $this->post('/admin/letters/'.$letter->id.'/delivered')->assertSessionHasNoErrors();
        $this->assertSame('delivered', $letter->fresh()->status);
        $this->assertNotNull($letter->fresh()->delivered_at);

        // Повторно тот же платёж к другому письму не принять; новое письмо — по новой цене.
        $this->post('/letters', $this->form())->assertRedirect('/letters');
        $second = Letter::latest('id')->firstOrFail();
        $this->assertSame(70000, $second->price_minor);
        $this->post('/admin/letters/'.$second->id.'/pay', ['payment_reference' => 'KASPI-55', 'payment_verified' => '1'])->assertSessionHasErrors('payment_reference');
        $this->post('/admin/letters/'.$second->id.'/reject', ['reason' => 'Оплата не поступила'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $second->fresh()->status);
    }
}
