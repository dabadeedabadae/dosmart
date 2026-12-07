<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Order;
use App\Models\Product;
use App\Models\VoiceMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Голосовое осуждённого родственнику: планшет → DoSmart → Сойлефон. */
class VoiceMessageTest extends TestCase
{
    use RefreshDatabase;

    private const SOILEPHONE = 'https://soilephone.test';

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = Institution::create(['name' => 'Учреждение 48', 'city' => 'Петропавловск', 'is_active' => true]);
        $this->institution->issueTabletCode();
        config(['pilot.prisoner_gateway_secret' => str_repeat('g', 40),
            'services.soilephone.url' => self::SOILEPHONE, 'services.soilephone.voice_secret' => str_repeat('s', 40)]);
    }

    /** Заявка с планшета: номер заявки и ключ для голосового. */
    private function order(): array
    {
        $product = Product::create(['name' => 'Чай', 'price' => 800]);

        return $this->postJson('/api/v1/guest/orders', ['request_id' => (string) Str::uuid(),
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'prisoner_name' => 'Иванов Иван Иванович',
            'squad_number' => '7', 'institution_id' => $this->institution->id, 'contact_phone' => '8 (701) 123-45-67', 'consent' => true,
        ])->assertCreated()->json();
    }

    private function tablet(): static
    {
        return $this->withHeader('X-Dosmart-Tablet-Gateway', str_repeat('g', 40))
            ->withHeader('X-Dosmart-Tablet', \App\Http\Middleware\RequirePrisonerTerminal::tabletToken($this->institution));
    }

    private function audio(int $bytes = 4000): string
    {
        return base64_encode("\0\0\0\x18ftypM4A ".str_repeat('a', $bytes));
    }

    private function send(array $order, array $extra = [])
    {
        return $this->tablet()->postJson('/api/v1/tablet/voice', $extra + ['order_number' => $order['order_number'],
            'voice_token' => $order['voice_token'], 'duration' => 12, 'audio' => $this->audio()]);
    }

    public function test_voice_is_delivered_to_soilephone_with_phone_and_name_from_the_order(): void
    {
        Http::fake([self::SOILEPHONE.'/*' => Http::response(['status' => 'delivered', 'message_id' => 555])]);
        $order = $this->order();

        $this->send($order)->assertCreated()->assertJsonPath('status', 'delivered')
            ->assertJsonPath('message', 'Голосовое отправлено родственнику в Сойлефон.');

        Http::assertSent(function (HttpRequest $request) {
            $fields = collect($request->data())->pluck('contents', 'name');

            return $request->url() === self::SOILEPHONE.'/api/integrations/dosmart/voice'
                && $request->hasHeader('Authorization', 'Bearer '.str_repeat('s', 40))
                && $fields['phone'] === '77011234567' && $fields['sender_name'] === 'Иванов Иван Иванович'
                && $fields['institution'] === 'Учреждение 48' && (int) $fields['duration'] === 12
                && str_starts_with($fields['dosmart_id'], 'dosmart-voice-');
        });
        $voice = VoiceMessage::firstOrFail();
        $this->assertSame(['delivered', 555, null], [$voice->status, (int) $voice->soilephone_message_id, $voice->audio]);
        $this->assertNotNull($voice->delivered_at);

        // Одно голосовое на заявку.
        $this->send($order)->assertStatus(409);
        $this->assertSame(1, VoiceMessage::count());

        // Учёт для оплаты Сойлефону — в отчёте админки и в карточке заказа.
        $this->actingAs(\App\Models\User::factory()->create());
        $this->get('/admin/report')->assertOk()->assertSee('Голосовые в Сойлефон');
        $this->get('/admin/orders/'.Order::firstOrFail()->id)->assertOk()->assertSee('12 с — доставлено в Сойлефон');
    }

    public function test_relative_without_soilephone_gets_nothing_and_audio_is_removed(): void
    {
        Http::fake([self::SOILEPHONE.'/*' => Http::response(['status' => 'no_soilephone'], 404)]);
        $this->send($this->order())->assertCreated()->assertJsonPath('status', 'no_soilephone');
        $voice = VoiceMessage::firstOrFail();
        $this->assertSame(['no_soilephone', null], [$voice->status, $voice->audio]);
    }

    public function test_network_failure_is_retried_by_scheduler(): void
    {
        Http::fakeSequence(self::SOILEPHONE.'/*')->push('boom', 502)->push(['status' => 'delivered', 'message_id' => 7]);
        $this->send($this->order())->assertCreated()->assertJsonPath('status', 'failed');
        $this->assertNotNull(VoiceMessage::firstOrFail()->audio);

        $this->artisan('voices:retry')->expectsOutput('Голосовых обработано: 1')->assertSuccessful();
        $voice = VoiceMessage::firstOrFail();
        $this->assertSame(['delivered', 2], [$voice->status, $voice->attempts]);
        $this->artisan('voices:retry')->expectsOutput('Голосовых обработано: 0');
    }

    public function test_not_configured_soilephone_keeps_voice_until_connected(): void
    {
        config(['services.soilephone.voice_secret' => '']);
        Http::fake();
        $this->send($this->order())->assertCreated()->assertJsonPath('status', 'new');
        Http::assertNothingSent();
        $this->assertSame(0, VoiceMessage::firstOrFail()->attempts);
    }

    public function test_only_a_tablet_with_the_order_key_can_send(): void
    {
        Http::fake();
        $order = $this->order();

        // Без шлюза планшета — нельзя.
        $this->postJson('/api/v1/tablet/voice', ['order_number' => $order['order_number'], 'voice_token' => $order['voice_token'],
            'duration' => 5, 'audio' => $this->audio()])->assertForbidden();
        // Чужой ключ или номер.
        $this->send($order, ['voice_token' => str_repeat('a', 64)])->assertNotFound();
        // Не m4a и слишком длинное.
        $this->send($order, ['audio' => base64_encode(str_repeat('x', 500))])->assertUnprocessable()->assertJsonValidationErrors('audio');
        $this->send($order, ['duration' => 45])->assertUnprocessable()->assertJsonValidationErrors('duration');
        $this->send($order, ['audio' => $this->audio(VoiceMessage::MAX_BYTES)])->assertUnprocessable();
        // Планшет другого учреждения.
        $other = Institution::create(['name' => 'Учреждение 66', 'city' => 'Павлодар', 'is_active' => true]);
        $other->issueTabletCode();
        $this->withHeader('X-Dosmart-Tablet', \App\Http\Middleware\RequirePrisonerTerminal::tabletToken($other))
            ->withHeader('X-Dosmart-Tablet-Gateway', str_repeat('g', 40))
            ->postJson('/api/v1/tablet/voice', ['order_number' => $order['order_number'], 'voice_token' => $order['voice_token'],
                'duration' => 5, 'audio' => $this->audio()])->assertNotFound();
        // Через 2 часа после заявки — поздно.
        $this->travel(VoiceMessage::WINDOW_MINUTES + 1)->minutes();
        $this->send($order)->assertStatus(410);

        $this->assertSame(0, VoiceMessage::count());
        Http::assertNothingSent();
    }
}
