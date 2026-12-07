<?php

namespace Tests\Feature;

use App\Models\DepositRequest;
use App\Models\Institution;
use App\Models\Letter;
use App\Models\LetterPhoto;
use App\Models\Order;
use App\Models\Prisoner;
use App\Models\User;
use App\Services\PrisonerAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Раздел 4 ТЗ: один платёж Kaspi — одна услуга, хранение писем 90 дней, норма передач 1 января. */
class LetterHousekeepingTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private Prisoner $prisoner;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\Setting::put(\App\Models\Setting::TOPUP_OPEN, '1'); // приём заявок на пополнение открыт
        $this->travelTo(Carbon::parse('2026-11-10 12:00', 'Asia/Almaty'));
        $this->institution = Institution::create(['name' => 'Учреждение 48', 'city' => 'Петропавловск', 'is_active' => true]);
        $this->prisoner = Prisoner::create(['full_name' => 'Абашкин Александр Александрович', 'institution_id' => $this->institution->id,
            'condition' => 'ordinary', 'spending_mode' => 'norm', 'parcel_code' => strtoupper(Str::random(24))]);
    }

    private function letter(): Letter
    {
        $this->post('/letters', ['institution_id' => $this->institution->id, 'prisoner_name' => 'Абашкин Александр Александрович',
            'sender_name' => 'Абашкина Мария', 'sender_phone' => '+7 705 621 8748', 'body' => 'Привет из дома',
            'photos' => [UploadedFile::fake()->image('1.jpg')], 'pages' => [UploadedFile::fake()->image('p.jpg')], 'rules' => '1'])->assertRedirect('/letters');

        return Letter::latest('id')->firstOrFail();
    }

    private function order(): Order
    {
        return Order::create(['order_number' => 'DOS-'.Str::random(8), 'display_number' => (string) random_int(1000000, 9999999),
            'prisoner_name' => 'Иванов Иван', 'institution_name' => 'Учреждение 07', 'contact_phone' => '+77011234567',
            'subtotal' => 900, 'delivery_fee' => 3000, 'total' => 3900, 'status' => 'pending', 'payment_status' => 'pending']);
    }

    public function test_one_kaspi_payment_counts_once_across_letters_top_ups_and_orders(): void
    {
        $user = User::factory()->create();
        $first = $this->letter();
        $second = $this->letter();
        $this->post('/topup', ['institution_id' => $this->institution->id, 'prisoner_name' => 'Абашкин Александр Александрович',
            'sender_name' => 'Абашкина Мария', 'sender_phone' => '+7 705 621 8748', 'amount' => 10000, 'rules' => '1', 'offer' => '1'])->assertRedirect('/topup');
        $deposit = DepositRequest::firstOrFail();
        $order = $this->order();
        $this->actingAs($user);

        $this->post('/admin/letters/'.$first->id.'/pay', ['payment_reference' => 'kaspi 1234 5678', 'payment_verified' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('KASPI12345678', $first->fresh()->payment_reference);

        // Тот же платёж с другим регистром и пробелами — ни на пополнение, ни на заказ, ни на другое письмо.
        $this->post('/admin/prisoners/requests/'.$deposit->id.'/credit', ['amount' => 10000, 'payment_reference' => 'Kaspi12345678', 'payment_verified' => '1'])
            ->assertSessionHasErrors('payment_reference');
        $this->assertSame('new', $deposit->fresh()->status);
        $this->assertSame(0, (int) $this->prisoner->fresh()->balance_minor);
        $this->patch('/admin/orders/'.$order->id.'/status', ['status' => 'paid', 'payment_verified' => 1, 'payment_reference' => 'KASPI 12345678'])
            ->assertSessionHasErrors('payment_reference');
        $this->assertSame('pending', $order->fresh()->status);
        $this->post('/admin/letters/'.$second->id.'/pay', ['payment_reference' => 'KASPI-12345678'.'', 'payment_verified' => '1'])->assertSessionHasNoErrors();
        $this->post('/admin/letters/'.$this->letter()->id.'/pay', ['payment_reference' => 'kaspi-12345678', 'payment_verified' => '1'])
            ->assertSessionHasErrors('payment_reference');

        // Платёж пополнения нельзя потом засчитать за заказ.
        $this->post('/admin/prisoners/requests/'.$deposit->id.'/credit', ['amount' => 10000, 'payment_reference' => 'TOPUP-99887766', 'payment_verified' => '1'])
            ->assertSessionHasNoErrors();
        $this->patch('/admin/orders/'.$order->id.'/status', ['status' => 'paid', 'payment_verified' => 1, 'payment_reference' => 'topup-99887766'])
            ->assertSessionHasErrors('payment_reference');
        $this->patch('/admin/orders/'.$order->id.'/status', ['status' => 'paid', 'payment_verified' => 1, 'payment_reference' => 'ORDER-55443322'])
            ->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_short_references_like_last_four_digits_are_not_blocked(): void
    {
        // На проде сотрудники пишут в заказ последние 4 цифры — один постоянный плательщик повторяется.
        $this->actingAs(User::factory()->create());
        foreach ([$this->order(), $this->order()] as $order) {
            $this->patch('/admin/orders/'.$order->id.'/status', ['status' => 'paid', 'payment_verified' => 1, 'payment_reference' => '1077'])
                ->assertSessionHasNoErrors();
            $this->assertSame('paid', $order->fresh()->status);
        }
    }

    public function test_letters_text_and_photos_are_deleted_after_90_days_but_numbers_stay(): void
    {
        $this->actingAs(User::factory()->create());
        $delivered = $this->letter();
        $waiting = $this->letter();
        foreach (['pay' => ['payment_reference' => 'KASPI-10000001', 'payment_verified' => '1'], 'printed' => [], 'delivered' => []] as $step => $data) {
            $this->post('/admin/letters/'.$delivered->id.'/'.$step, $data)->assertSessionHasNoErrors();
        }
        $this->post('/admin/letters/incoming', ['institution_id' => $this->institution->id, 'prisoner_name' => 'Абашкин Александр Александрович',
            'relative_name' => 'Абашкина Мария', 'relative_phone' => '+7 705 621 8748', 'body' => 'Письмо из колонии',
            'pages' => [UploadedFile::fake()->image('1.jpg')]])->assertSessionHasNoErrors();
        $incoming = Letter::where('direction', 'from_prisoner')->firstOrFail();
        $this->post('/admin/letters/send', ['ids' => [$incoming->id]]);
        $token = Str::afterLast(session('sent_links')[0]['link'], '/l/');
        $this->post('/admin/letters/'.$incoming->id.'/pay', ['payment_reference' => 'KASPI-10000002', 'payment_verified' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(5, LetterPhoto::count());

        // 89 дней — ещё храним.
        $this->travel(89)->days();
        $this->artisan('letters:prune')->expectsOutput('Очищено писем: 0')->assertSuccessful();
        $this->get('/l/'.$token)->assertOk()->assertSee('Письмо из колонии');

        $this->travel(2)->days();
        $this->artisan('letters:prune')->expectsOutput('Очищено писем: 2')->assertSuccessful();
        foreach ([$delivered, $incoming] as $letter) {
            $letter = $letter->fresh();
            $this->assertSame('', $letter->body);
            $this->assertNotNull($letter->purged_at);
            $this->assertSame(0, $letter->photos()->count());
            // Номер, сумма, даты и оплата остаются.
            $this->assertNotNull($letter->paid_at);
            $this->assertGreaterThan(0, $letter->price_minor);
            $this->assertNotNull($letter->payment_reference);
        }
        // Неоплаченное письмо родственника не трогаем: оно не доставлено.
        $this->assertSame('Привет из дома', $waiting->fresh()->body);
        $this->assertSame(2, LetterPhoto::count());
        $this->get('/l/'.$token)->assertOk()->assertSee('Письмо удалено')->assertDontSee('Письмо из колонии');
        $this->get('/admin/letters/'.$delivered->id.'/print')->assertOk()->assertSee('удалены по сроку хранения');
        $this->artisan('letters:prune')->expectsOutput('Очищено писем: 0');
        $this->get('/letters')->assertSee('Храним письмо 90 дней');
    }

    public function test_parcel_budget_keeps_working_on_january_first_before_staff_enters_new_year(): void
    {
        // Нормы и МРП введены только на 2026 год.
        $this->institution->forceFill(['parcel_limits_mrp' => [2026 => ['ordinary' => 10, 'eased' => 15, 'strict' => 5, 'privileged' => 20]],
            'parcel_mrp_rates' => [2026 => 4325]])->save();
        $accounts = app(PrisonerAccounts::class);
        $budget = fn () => $accounts->parcelBudget($this->prisoner->fresh()->load('institution'));
        $this->assertSame(10 * 4325 * 100, $budget()['remaining_minor']);

        $this->travelTo(Carbon::parse('2027-01-01 00:05', 'Asia/Almaty'));
        $this->assertSame(['period' => '01.2027', 'norm_mrp' => 10, 'rate_tenge' => 4325, 'remaining_minor' => 10 * 4325 * 100], $budget());

        // Сотрудник ввёл МРП на 2027 — берётся новый.
        $this->institution->forceFill(['parcel_mrp_rates' => [2026 => 4325, 2027 => 4500]])->save();
        $this->assertSame(10 * 4500 * 100, $budget()['remaining_minor']);
    }
}
