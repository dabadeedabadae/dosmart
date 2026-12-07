<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\DepositRequest;
use App\Models\Institution;
use App\Models\Prisoner;
use App\Models\Setting;
use App\Services\PrisonerAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Пополнение счёта осуждённого родственником: заявка на сайте → оплата в Kaspi с номером заявки →
 * сотрудник DoSmart сверяет поступление и зачисляет. Без кодов и регистрации.
 */
class TopUpController extends Controller
{
    public function form()
    {
        return response()->view('shop.topup', [
            'institutions' => Institution::where('is_active', true)->orderBy('name')->get(),
            'kaspiUrl' => config('pilot.kaspi_url'),
            'cap' => PrisonerAccounts::RELATIVE_TRANSFERS_MRP,
            'perMonth' => PrisonerAccounts::RELATIVE_TRANSFERS_PER_MONTH,
            'open' => Setting::topUpOpen(),
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    /** Только остаток лимита пополнений — ни счёта, ни других данных. */
    public function check(Request $request, PrisonerAccounts $accounts)
    {
        $data = $request->validate(['institution_id' => 'required|integer', 'prisoner_name' => 'required|string|min:3|max:255']);
        $prisoner = $this->recipient($accounts, (int) $data['institution_id'], $data['prisoner_name']);
        if (! $prisoner instanceof Prisoner) {
            return response()->json(['found' => false, 'namesakes' => $prisoner === 'namesakes'])->header('Cache-Control', 'private, no-store');
        }
        $room = $accounts->relativeTopUpRoom($prisoner);

        return response()->json(['found' => true, 'count_left' => $room['count_left'], 'amount_left_minor' => $room['amount_left_minor']])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PrisonerAccounts $accounts)
    {
        Setting::assertTopUpOpen();
        $request->merge(['sender_phone' => '+'.preg_replace('/\D/', '', (string) $request->input('sender_phone'))]);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'prisoner_name' => 'required|string|min:3|max:255',
            'sender_name' => 'required|string|min:3|max:255',
            'sender_phone' => ['required', 'regex:/^\+7[0-9]{10}$/'],
            'amount' => 'required|integer|min:500|max:1000000',
            'rules' => 'accepted',
            'offer' => 'accepted',
        ], [
            'offer.accepted' => 'Подтвердите, что согласны с публичной офертой.',
            'sender_phone.regex' => 'Укажите номер WhatsApp в формате +7 705 621 8748.',
            'rules.accepted' => 'Подтвердите, что согласны с правилами пополнения.',
            'amount.min' => 'Минимальная сумма — 500 ₸.',
            'sender_name.required' => 'Укажите ваши ФИО.',
        ]);
        $deposit = DB::transaction(function () use ($accounts, $data) {
            $found = $this->recipient($accounts, (int) $data['institution_id'], $data['prisoner_name']);
            if (! $found instanceof Prisoner) {
                throw ValidationException::withMessages(['prisoner_name' => $found === 'namesakes'
                    ? 'В учреждении несколько человек с такими ФИО. Напишите нам в WhatsApp.'
                    : 'Такого человека нет в списке учреждения. Проверьте ФИО — полностью, как в документах.']);
            }
            // Блокируем карточку, чтобы две заявки одновременно не обошли лимит.
            $prisoner = Prisoner::with('institution')->whereKey($found->id)->lockForUpdate()->firstOrFail();
            $room = $accounts->relativeTopUpRoom($prisoner);
            $amount = PrisonerAccounts::minor($data['amount']);
            if ($room['count_left'] === 0) {
                throw ValidationException::withMessages(['amount' => 'В этом месяце уже есть 2 пополнения — больше по закону нельзя (ст. 108 УИК РК).']);
            }
            if ($room['amount_left_minor'] !== null && $amount > $room['amount_left_minor']) {
                throw ValidationException::withMessages(['amount' => 'Можно пополнить не больше чем на '.number_format($room['amount_left_minor'] / 100, 0, ',', ' ').' ₸ в этом месяце (ст. 108 УИК РК).']);
            }

            return $prisoner->depositRequests()->create([
                'sender_name' => trim($data['sender_name']), 'sender_phone' => $data['sender_phone'], 'amount_minor' => $amount,
                'offer_accepted_at' => now(), 'offer_version' => Setting::OFFER_VERSION,
            ]);
        });

        return redirect()->route('topup.form')->with('topup', ['number' => $deposit->number(), 'amount' => $data['amount']]);
    }

    /** Карточка по точным ФИО в учреждении; 'namesakes' — несколько; null — не найдено. */
    private function recipient(PrisonerAccounts $accounts, int $institutionId, string $name): Prisoner|string|null
    {
        if (! Institution::whereKey($institutionId)->where('is_active', true)->exists()) {
            return null;
        }
        $found = $accounts->recipientByName($institutionId, $name);
        if ($found->count() > 1) {
            return 'namesakes';
        }

        return $found->isEmpty() ? null : Prisoner::with('institution')->find($found->first()->id);
    }
}
