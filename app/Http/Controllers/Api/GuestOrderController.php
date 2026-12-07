<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Services\TerminalSubmission;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GuestOrderController extends Controller
{
    public function store(Request $request, TerminalSubmission $service)
    {
        $request->validate(['contact_phone' => 'required|string|max:30']);
        $phone = preg_replace('/[\s()+-]/', '', $request->input('contact_phone'));
        if (strlen($phone) === 11 && str_starts_with($phone, '8')) {
            $phone = '7'.substr($phone, 1);
        }
        $request->merge(['contact_phone' => '+'.$phone]);
        $data = $request->validate([
            'request_id' => 'required|uuid',
            'items' => 'required|array|min:1|max:100',
            'items.*.product_id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|integer|min:1|max:1000',
            'squad_number' => 'nullable|string|max:50',
            'prisoner_name' => 'required|string|min:3|max:255',
            'institution_id' => ['required', 'integer', Rule::exists('institutions', 'id')->where('is_active', true)],
            'contact_phone' => ['required', 'string', 'regex:/^\+[1-9][0-9]{9,14}$/'],
            'consent' => 'required|accepted',
        ]);
        $data['institution_name'] = Institution::findOrFail($data['institution_id'])->name;
        $data['institution_id'] = (int) $data['institution_id'];
        // Заказ «через родственника» из личного кабинета: получатель известен — проверяем его норму передач.
        // Неизвестный или истёкший токен не мешает заказу: он оформляется как раньше (так не теряются заявки ни с какой версии приложения).
        $prisoner = $request->bearerToken() !== null ? PrisonerAccountController::sessionPrisoner((string) $request->bearerToken()) : null;
        if ($prisoner) {
            if ((int) $prisoner->institution_id !== $data['institution_id']) {
                throw ValidationException::withMessages(['institution_id' => 'Выберите своё учреждение.']);
            }
            $data['prisoner'] = $prisoner;
        }
        $data['items'] = array_map(fn ($item) => ['product_id' => (int) $item['product_id'], 'quantity' => (int) $item['quantity']], $data['items']);
        // Public guest request, not a verified Soylephone identity. The random
        // client UUID isolates retries; neither credentials nor PII are returned.
        // Keep the namespace inside the hash: terminal_subject is varchar(64).
        $order = $service->submit($data, hash('sha256', 'guest:'.$data['request_id']), 'website');

        return response()->json([
            'order_number' => $order->getRawOriginal('order_number'), 'display_order_number' => $order->order_number, 'status' => $order->status, 'subtotal' => $order->subtotal,
            // Ключ для голосового родственнику (POST /api/v1/tablet/voice); без шлюза планшета он бесполезен.
            'voice_token' => \App\Models\VoiceMessage::tokenFor($order),
        ], 201)->header('Cache-Control', 'no-store');
    }
}
