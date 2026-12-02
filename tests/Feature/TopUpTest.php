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
        $this->travelTo(Carbon::parse('2026-11-10 12:00', 'Asia/Almaty'));
        $this->institution = Institution::create(['name' => 'Учреждение 48', 'city' => 'Караганда', 'is_active' => true]);
        $this->prisoner = Prisoner::create(['full_name' => 'Абашкин Александр Александрович', 'institution_id' => $this->institution->id,
            'condition' => 'ordinary', 'spending_mode' => 'norm', 'parcel_code' => strtoupper(Str::random(24))]);
    }

    private function form(array $over = []): array
    {
        return $over + ['institution_id' => $this->institution->id, 'prisoner_name' => 'абашкин  александр александрович',
            'sender_name' => 'Абашкина Мария', 'sender_phone' => '+7 705 621 8748', 'amount' => 10000, 'rules' => '1'];
    }

    public function test_relative_tops_up_by_name_with_rules_and_sees_only_the_remaining_limit(): void
    {
        $this->get('/topup')->assertOk()->assertSee('Правила пополнения')->assertSee('ст. 108 УИК РК')->assertDontSee('Код');
        $this->get('/shop')->assertSee('Пополнить счёт');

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
}
