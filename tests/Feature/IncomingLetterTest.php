<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Letter;
use App\Models\Prisoner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class IncomingLetterTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Prisoner $prisoner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = Institution::create(['name' => 'Учреждение 48', 'city' => 'Петропавловск', 'is_active' => true]);
        $this->prisoner = Prisoner::create(['full_name' => 'Абашкин Александр Александрович', 'institution_id' => $this->institution->id,
            'condition' => 'ordinary', 'squad' => '7', 'parcel_code' => strtoupper(Str::random(24))]);
    }

    private function form(array $over = []): array
    {
        return $over + ['institution_id' => $this->institution->id, 'prisoner_name' => 'Абашкин Александр Александрович',
            'relative_name' => 'Абашкина Мария Ивановна', 'relative_phone' => '+7 705 621 8748',
            'pages' => [UploadedFile::fake()->image('page1.jpg', 300, 400)]];
    }

    /** Создаёт письмо от осуждённого, отправляет его рассылкой и возвращает [письмо, токен, сообщение для WhatsApp]. */
    private function createIncoming(array $over = []): array
    {
        $this->post('/admin/letters/incoming', $this->form($over))->assertSessionHasNoErrors()->assertRedirect('/admin/letters/incoming/create');
        $letter = Letter::latest('id')->firstOrFail();
        $this->assertNull($letter->access_token_hash);
        $this->post('/admin/letters/send', ['ids' => [$letter->id]])->assertRedirect('/admin/letters/send');
        $link = session('sent_links')[0];
        $token = Str::afterLast($link['link'], '/l/');

        return [$letter->fresh(), $token, $link];
    }

    public function test_only_staff_creates_incoming_letters(): void
    {
        $this->get('/admin/letters/incoming/create')->assertRedirect('/admin/login');
        $this->post('/admin/letters/incoming', $this->form())->assertRedirect('/admin/login');
        $this->assertSame(0, Letter::count());
    }

    public function test_staff_creates_letter_and_gets_whatsapp_text_with_one_time_link(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/admin/letters/incoming/create')->assertOk()->assertSee('Новое письмо от осуждённого');
        $this->post('/admin/letters/incoming', $this->form(['pages' => []]))->assertSessionHasErrors('pages');
        $this->post('/admin/letters/incoming', $this->form(['prisoner_name' => 'Нет Такого Человека']))->assertSessionHasErrors('prisoner_name');
        $this->post('/admin/letters/incoming', $this->form(['relative_phone' => '123']))->assertSessionHasErrors('relative_phone');
        $this->assertSame(0, Letter::count());

        [$letter, $token, $link] = $this->createIncoming(['pages' => [UploadedFile::fake()->image('1.jpg'), UploadedFile::fake()->image('2.jpg')]]);
        // 2 страницы = 2 листа × 300 + отправка 500 = 1 100 ₸.
        $this->assertSame(['from_prisoner', 'new', 2, 2, 110000, 'Абашкина Мария Ивановна', '+77056218748'],
            [$letter->direction, $letter->status, $letter->sheets, $letter->photos_count, $letter->price_minor, $letter->relative_name, $letter->relative_phone]);
        $this->assertSame(['letter_page', 'letter_page'], $letter->photos()->pluck('kind')->all());
        $this->assertGreaterThanOrEqual(40, strlen($token));
        // В базе только хэш ссылки.
        $this->assertSame(hash('sha256', $token), $letter->access_token_hash);
        $this->assertStringNotContainsString($token, json_encode(Letter::first()->getAttributes()));
        $this->assertSame('https://dos-mart.kz/l/'.$token, 'https://dos-mart.kz/l/'.Str::afterLast($link['link'], '/l/'));
        $this->assertStringContainsString('Вам письмо от Абашкин Александр Александрович (Учреждение 48), № П-'.$letter->id, $link['text']);
        $this->assertStringContainsString('оплатите 1 100 ₸ через Kaspi с номером П-'.$letter->id, $link['text']);
        $this->assertStringStartsWith('https://wa.me/77056218748?text=', $link['wa']);

        // 1 страница = 800 ₸; без фото, только текст — по тексту.
        [$one] = $this->createIncoming();
        $this->assertSame(80000, $one->price_minor);
        [$typed] = $this->createIncoming(['pages' => [], 'body' => str_repeat('я', 3001)]);
        $this->assertSame([2, 0, 110000], [$typed->sheets, $typed->photos_count, $typed->price_minor]);

        // Ссылка видна только сразу после создания.
        $this->get('/admin/letters?direction=from_prisoner')->assertOk()->assertSee('П-'.$letter->id)->assertDontSee($token);
        $this->get('/admin/letters/'.$letter->id.'/print')->assertOk()->assertSee('От кого:')->assertSee('Абашкина Мария Ивановна');
    }

    public function test_namesakes_are_chosen_by_staff(): void
    {
        Prisoner::create(['full_name' => 'Абашкин Александр Александрович', 'institution_id' => $this->institution->id,
            'condition' => 'ordinary', 'squad' => '9', 'parcel_code' => strtoupper(Str::random(24))]);
        $this->actingAs(User::factory()->create());
        $this->post('/admin/letters/incoming', $this->form())->assertSessionHasErrors('prisoner_id')->assertSessionHas('candidates');
        $this->assertSame(0, Letter::count());
        [$letter] = $this->createIncoming(['prisoner_id' => $this->prisoner->id]);
        $this->assertSame($this->prisoner->id, $letter->prisoner_id);
    }

    public function test_relative_sees_nothing_before_payment_and_everything_after(): void
    {
        $this->actingAs(User::factory()->create());
        [$letter, $token] = $this->createIncoming(['body' => 'Секретный текст письма', 'pages' => [UploadedFile::fake()->image('1.jpg'), UploadedFile::fake()->image('2.png')]]);
        $photoId = $letter->photos()->orderBy('id')->value('id');
        auth()->logout();

        // До оплаты: кто, откуда, когда, сколько. Ни текста, ни фото, ни их количества.
        $before = $this->get('/l/'.$token)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('П-'.$letter->id)
            ->assertSee('Абашкин Александр Александрович')->assertSee('Учреждение 48')->assertSee('1 100 ₸');
        $this->assertStringContainsString('no-store', $before->headers->get('Cache-Control'));
        $html = $before->getContent();
        foreach (['Секретный текст', '/photo/', 'data:image', 'Страница 1', 'Страниц письма', 'страница письма', '<img'] as $hidden) {
            $this->assertStringNotContainsStringIgnoringCase($hidden, $html);
        }
        $this->get('/l/'.$token.'/photo/'.$photoId)->assertNotFound();

        // Неверная ссылка, чужое письмо, письмо родственника по id — 404 без подробностей.
        $this->get('/l/'.Str::random(48))->assertNotFound();
        $this->get('/l/short')->assertNotFound();
        $this->get('/l/'.$token.'x')->assertNotFound();
        $this->get('/admin/letters/'.$letter->id.'/print')->assertRedirect('/admin/login');

        // Сотрудник сверил оплату — письмо открылось.
        $this->actingAs(User::factory()->create());
        $this->post('/admin/letters/'.$letter->id.'/pay', ['payment_reference' => 'KASPI-777', 'payment_verified' => '1'])->assertSessionHasNoErrors();
        $this->post('/admin/letters/'.$letter->id.'/printed')->assertNotFound();
        auth()->logout();

        $this->get('/l/'.$token)->assertOk()->assertSee('Секретный текст письма')
            ->assertSee('/l/'.$token.'/photo/'.$photoId, false)
            ->assertSee('/letters?institution_id='.$this->institution->id, false);
        $photo = $this->get('/l/'.$token.'/photo/'.$photoId)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $photo->headers->get('Cache-Control'));
        $this->assertSame(base64_decode($letter->photos()->orderBy('id')->value('data')), $photo->getContent());

        // Фото другого письма по этой ссылке — 404.
        $this->actingAs(User::factory()->create());
        [$other] = $this->createIncoming();
        auth()->logout();
        $this->get('/l/'.$token.'/photo/'.$other->photos()->value('id'))->assertNotFound();
    }

    public function test_new_link_replaces_old_and_rejected_letter_is_closed(): void
    {
        $this->actingAs(User::factory()->create());
        [$letter, $token] = $this->createIncoming();
        $this->post('/admin/letters/'.$letter->id.'/link')->assertRedirect()->assertSessionHas('incoming_link');
        $newToken = Str::afterLast(session('incoming_link')['link'], '/l/');
        $this->assertNotSame($token, $newToken);
        $this->get('/l/'.$token)->assertNotFound();
        $this->get('/l/'.$newToken)->assertOk();

        $this->post('/admin/letters/'.$letter->id.'/reject', ['reason' => 'Родственник отказался'])->assertSessionHasNoErrors();
        $this->get('/l/'.$newToken)->assertNotFound();
        $this->post('/admin/letters/'.$letter->id.'/link')->assertNotFound();
    }

    public function test_letters_to_prisoners_are_never_reachable_by_link_and_list_is_split_by_direction(): void
    {
        $this->post('/letters', ['institution_id' => $this->institution->id, 'prisoner_name' => 'Абашкин Александр Александрович',
            'sender_name' => 'Абашкина Мария', 'sender_phone' => '+7 705 621 8748', 'body' => 'Привет из дома', 'rules' => '1'])->assertRedirect('/letters');
        $outgoing = Letter::firstOrFail();
        $this->assertSame('to_prisoner', $outgoing->fresh()->direction);
        $token = Str::random(48);
        $outgoing->forceFill(['access_token_hash' => hash('sha256', $token)])->save();
        $this->get('/l/'.$token)->assertNotFound();

        $this->actingAs(User::factory()->create());
        [$incoming] = $this->createIncoming();
        $this->get('/admin/letters')->assertOk()->assertSee('П-'.$outgoing->id)->assertDontSee('П-'.$incoming->id.' ·', false);
        $this->get('/admin/letters?direction=from_prisoner')->assertOk()->assertSee('П-'.$incoming->id)->assertDontSee('Привет из дома');
    }
}
