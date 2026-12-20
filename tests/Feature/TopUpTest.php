<?php

namespace Tests\Feature;

use App\Models\DepositRequest;
use App\Models\Institution;
use App\Models\Prisoner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class TopUpTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Prisoner $prisoner;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\Setting::put(\App\Models\Setting::TOPUP_OPEN, '1'); // приём заявок на пополнение открыт
        $this->travelTo(Carbon::parse('2026-11-10 12:00', 'Asia/Almaty'));
        $this->institution = Institution::create(['name' => 'Учреждение 48', 'city' => 'Караганда', 'is_active' => true]);
        $this->prisoner = Prisoner::create(['full_name' => 'Абашкин Александр Александрович', 'institution_id' => $this->institution->id,
            'condition' => 'ordinary', 'spending_mode' => 'norm', 'parcel_code' => strtoupper(Str::random(24))]);
    }

    private function form(array $over = []): array
    {
        return $over + ['institution_id' => $this->institution->id, 'prisoner_name' => 'абашкин  александр александрович',
            'sender_name' => 'Абашкина Мария', 'sender_phone' => '+7 705 621 8748', 'amount' => 10000, 'rules' => '1', 'offer' => '1'];
    }

    public function test_relative_tops_up_by_name_with_rules_and_sees_only_the_remaining_limit(): void
    {
        $this->get('/topup')->assertOk()->assertSee('Условия')->assertDontSee('пополн')->assertSee('ст. 108 УИК РК')->assertDontSee('Код');
        $this->get('/shop')->assertSee('Внести аванс');

        $check = fn (string $name) => $this->postJson('/topup/check', ['institution_id' => $this->institution->id, 'prisoner_name' => $name]);
        $check('Нет Такого Человека')->assertOk()->assertExactJson(['found' => false, 'namesakes' => false]);
        // 20 МРП × 4 325 ₸ = 86 500 ₸, 2 перевода в месяц; счёт и данные человека не показываем.
        $check('Абашкин Александр Александрович')->assertOk()
            ->assertExactJson(['found' => true, 'count_left' => 2, 'amount_left_minor' => 8_650_000]);

        $this->post('/topup', $this->form(['rules' => null]))->assertSessionHasErrors('rules');
        $this->post('/topup', $this->form(['prisoner_name' => 'Нет Такого Человека']))->assertSessionHasErrors('prisoner_name');
        $this->post('/topup', $this->form(['amount' => 90000]))->assertSessionHasErrors('amount');
        $this->assertSame(0, DepositRequest::count());

        $this->post('/topup', $this->form())->assertRedirect('/topup')->assertSessionHas('topup.number', 'Р-'.DepositRequest::first()->id);
        $deposit = DepositRequest::firstOrFail();
        $this->assertSame([$this->prisoner->id, 1_000_000, '+77056218748', 'new'], [$deposit->prisoner_id, $deposit->amount_minor, $deposit->sender_phone, $deposit->status]);
        // Неоплаченная заявка держит место: осталось 1 пополнение на 76 500 ₸.
        $check('Абашкин Александр Александрович')->assertJson(['count_left' => 1, 'amount_left_minor' => 7_650_000]);
        $this->post('/topup', $this->form(['amount' => 5000]))->assertRedirect('/topup');
        $this->post('/topup', $this->form(['amount' => 1000]))->assertSessionHasErrors('amount');
        $this->assertSame(2, DepositRequest::count());

        // Через 3 дня неоплаченные заявки перестают держать лимит.
        $this->travel(4)->days();
        $check('Абашкин Александр Александрович')->assertJson(['count_left' => 2]);
    }

    public function test_staff_credits_after_kaspi_check_and_cannot_credit_over_the_law_limit(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([40000, 40000] as $amount) {
            $this->post('/topup', $this->form(['amount' => $amount]))->assertRedirect('/topup');
        }
        [$first, $second] = DepositRequest::orderBy('id')->get()->all();
        $credit = fn (DepositRequest $d, int $amount, string $ref) => $this->post('/admin/prisoners/requests/'.$d->id.'/credit',
            ['amount' => $amount, 'payment_reference' => $ref, 'payment_verified' => '1']);
        $credit($first, 40000, 'KASPI-1')->assertSessionHasNoErrors();
        $this->assertSame(4_000_000, $this->prisoner->fresh()->balance_minor);
        // Пришло больше, чем можно по ст. 108 (40 000 + 50 000 > 86 500) — не зачисляем.
        $credit($second, 50000, 'KASPI-2')->assertSessionHasErrors('payment_reference');
        $credit($second, 40000, 'KASPI-2')->assertSessionHasNoErrors();
        $this->assertSame(8_000_000, $this->prisoner->fresh()->balance_minor);
        // Два перевода в этом месяце уже были — третья заявка не оформится.
        $this->post('/topup', $this->form(['amount' => 500]))->assertSessionHasErrors('amount');
    }

    public function test_when_closed_form_is_visible_but_nobody_can_send_a_request(): void
    {
        \App\Models\Setting::put(\App\Models\Setting::TOPUP_OPEN, '0');
        // Кнопка на главной и форма остаются — просто «Оставить заявку» неактивна.
        $this->get('/shop')->assertSee('Внести аванс');
        $this->get('/topup')->assertOk()->assertSee('Оставить заявку')->assertSee('disabled data-closed="1"', false)
            ->assertSee('Приём заявок временно недоступен');
        // В обход кнопки сервер тоже не примет.
        $this->post('/topup', $this->form())->assertSessionHasErrors(['amount' => 'Приём заявок временно недоступен. Попробуйте позже.']);
        $this->assertSame(0, DepositRequest::count());

        // Сотрудник открывает приём в админке — всё работает.
        $this->actingAs(\App\Models\User::factory()->create());
        $this->get('/admin/prisoners/requests')->assertSee('Приём заявок на сайте: закрыт')->assertSee('Реквизиты не заполнены');
        // Без реквизитов продавца оферта неполная — открыть приём нельзя.
        $this->patch('/admin/prisoners/requests/topup', ['open' => 1])->assertSessionHasErrors('open');
        $this->assertFalse(\App\Models\Setting::topUpOpen());
        $this->patch('/admin/prisoners/requests/seller', ['seller_details' => "ТОО «Тест»\nБИН 000000000000"])->assertSessionHasNoErrors();
        $this->get('/offer')->assertOk()->assertSee('БИН 000000000000');
        $this->patch('/admin/prisoners/requests/topup', ['open' => 1])->assertSessionHasNoErrors();
        $this->get('/topup')->assertDontSee('data-closed="1"', false)->assertDontSee('Приём заявок временно недоступен');
        $this->post('/topup', $this->form())->assertRedirect('/topup');
        $this->assertSame(1, DepositRequest::count());
        $this->patch('/admin/prisoners/requests/topup', ['open' => 0]);
        $this->assertFalse(\App\Models\Setting::topUpOpen());
    }

    public function test_closed_by_default_for_guests(): void
    {
        \App\Models\Setting::where('key', \App\Models\Setting::TOPUP_OPEN)->delete();
        $this->assertFalse(\App\Models\Setting::topUpOpen());
        $this->patch('/admin/prisoners/requests/topup', ['open' => 1])->assertRedirect('/admin/login');
        $this->assertFalse(\App\Models\Setting::topUpOpen());
    }

    public function test_offer_page_and_consent_is_required_and_recorded(): void
    {
        $this->get('/offer')->assertOk()->assertSee('Договор розничной купли-продажи товаров с предоплатой')->assertSee('Реквизиты уточняются');
        $this->get('/shop')->assertSee('Публичная оферта');
        $this->get('/topup')->assertSee('публичной оферты')->assertSee('Внести аванс');
        $this->post('/topup', $this->form(['offer' => null]))->assertSessionHasErrors(['offer' => 'Подтвердите, что согласны с публичной офертой.']);
        $this->assertSame(0, DepositRequest::count());
        $this->post('/topup', $this->form())->assertRedirect('/topup');
        $deposit = DepositRequest::firstOrFail();
        $this->assertSame(\App\Models\Setting::OFFER_VERSION, $deposit->offer_version);
        $this->assertNotNull($deposit->offer_accepted_at);
    }

    public function test_offer_uses_seller_page_details_when_admin_field_is_empty(): void
    {
        config(['consumer.seller' => ['name' => 'ИП Тестовый', 'registration' => 'ИИН 000000000001', 'address_ru' => 'г. Тест, ул. Тест 1', 'phone' => '+7 700 000 0000', 'email' => 'test@example.com']]);
        $this->get('/offer')->assertOk()->assertSee('ИП Тестовый')->assertSee('ИИН 000000000001')->assertSee('Адрес: г. Тест, ул. Тест 1')->assertDontSee('Реквизиты уточняются');
        config(['consumer.seller' => []]);
        $this->get('/offer')->assertOk()->assertSee('Реквизиты уточняются');
    }
}
