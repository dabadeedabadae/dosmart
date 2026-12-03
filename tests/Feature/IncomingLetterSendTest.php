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

/** Массовая рассылка писем от осуждённых: группами по 5, последняя — сколько осталось. */
class IncomingLetterSendTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = Institution::create(['name' => 'Учреждение 48', 'city' => 'Петропавловск', 'is_active' => true]);
        Prisoner::create(['full_name' => 'Абашкин Александр Александрович', 'institution_id' => $this->institution->id,
            'condition' => 'ordinary', 'parcel_code' => strtoupper(Str::random(24))]);
    }

    private function saveLater(int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            $this->post('/admin/letters/incoming', ['institution_id' => $this->institution->id, 'prisoner_name' => 'Абашкин Александр Александрович',
                'relative_name' => 'Родственник '.$i, 'relative_phone' => '+7 705 621 87'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'pages' => [UploadedFile::fake()->image('1.jpg')]])
                ->assertRedirect('/admin/letters/incoming/create')->assertSessionHas('success', 'Письмо П-'.Letter::max('id').' сохранено.');
        }
    }

    public function test_only_staff_sees_and_sends(): void
    {
        $this->get('/admin/letters/send')->assertRedirect('/admin/login');
        $this->post('/admin/letters/send', ['ids' => [1]])->assertRedirect('/admin/login');
    }

    public function test_letters_saved_for_later_are_sent_in_groups_of_five_and_last_group_has_the_rest(): void
    {
        $this->actingAs(User::factory()->create());
        $this->saveLater(12);
        $this->assertSame(12, Letter::whereNull('link_sent_at')->whereNull('access_token_hash')->count());

        $page = $this->get('/admin/letters/send')->assertOk()->assertSee('Ждут отправки: 12')
            ->assertSee('Группа 1 · писем: 5')->assertSee('Группа 2 · писем: 5')->assertSee('Группа 3 · писем: 2')
            ->assertDontSee('Группа 4');
        $this->get('/admin/letters?direction=from_prisoner')->assertSee('Рассылка <span>12</span>', false)->assertSee('ссылка ещё не отправлена');

        $ids = Letter::orderBy('id')->pluck('id');
        // Больше 5 за раз нельзя.
        $this->post('/admin/letters/send', ['ids' => $ids->take(6)->all()])->assertSessionHasErrors('ids');

        // Группа 3 (2 письма) — можно отправить раньше остальных.
        $this->post('/admin/letters/send', ['ids' => $ids->slice(10)->values()->all()])->assertRedirect('/admin/letters/send');
        $sent = session('sent_links');
        $this->assertCount(2, $sent);
        $this->assertStringStartsWith('https://wa.me/77056218711?text=', $sent[0]['wa']);
        foreach ($sent as $i => $item) {
            $token = Str::afterLast(rawurldecode($item['wa']), '/l/');
            $this->assertStringContainsString('/l/'.$token, $item['text']);
            $letter = Letter::findOrFail($ids[10 + $i]);
            $this->assertSame(hash('sha256', $token), $letter->access_token_hash);
            $this->assertNotNull($letter->link_sent_at);
            auth()->logout();
            $this->get('/l/'.$token)->assertOk()->assertSee($letter->number());
            $this->actingAs(User::factory()->create());
        }

        // Повторно ту же группу (двойной клик, коллега) — новые ссылки не выдаются, старые продолжают работать.
        $hash = Letter::findOrFail($ids[10])->access_token_hash;
        $this->post('/admin/letters/send', ['ids' => $ids->slice(10)->values()->all()])->assertSessionHasErrors('ids');
        $this->assertSame($hash, Letter::findOrFail($ids[10])->access_token_hash);

        $this->get('/admin/letters/send')->assertSee('Ждут отправки: 10')->assertSee('Группа 2 · писем: 5')->assertDontSee('Группа 3');
        $this->post('/admin/letters/send', ['ids' => $ids->take(5)->all()]);
        $this->assertCount(5, session('sent_links'));
        $this->post('/admin/letters/send', ['ids' => $ids->slice(5, 5)->values()->all()]);
        $this->get('/admin/letters/send')->assertSee('Ждут отправки: 0')->assertSee('Все письма отправлены');
    }

    public function test_group_skips_letters_already_sent_paid_or_from_relatives(): void
    {
        $this->actingAs(User::factory()->create());
        $this->saveLater(3);
        [$a, $b, $c] = Letter::orderBy('id')->get()->all();
        $this->post('/admin/letters/'.$b->id.'/link')->assertSessionHas('incoming_link');
        $this->post('/admin/letters/'.$c->id.'/reject', ['reason' => 'Отказ'])->assertSessionHasNoErrors();
        $this->post('/letters', ['institution_id' => $this->institution->id, 'prisoner_name' => 'Абашкин Александр Александрович',
            'sender_name' => 'Мама', 'sender_phone' => '+7 705 000 0000', 'body' => 'Привет', 'rules' => '1']);
        $outgoing = Letter::where('direction', 'to_prisoner')->firstOrFail();

        $this->post('/admin/letters/send', ['ids' => [$a->id, $b->id, $c->id, $outgoing->id]])->assertRedirect('/admin/letters/send');
        $this->assertSame(['П-'.$a->id], array_column(session('sent_links'), 'number'));
        $this->assertNull($outgoing->fresh()->access_token_hash);
    }

    public function test_after_saving_form_is_ready_for_next_letter_with_same_institution(): void
    {
        $this->actingAs(User::factory()->create());
        $this->saveLater(2);
        $this->get('/admin/letters/incoming/create')->assertOk()->assertSee('Рассылка — ждут отправки: 2');
        $this->followingRedirects()->post('/admin/letters/incoming', ['institution_id' => $this->institution->id,
            'prisoner_name' => 'Абашкин Александр Александрович', 'relative_name' => 'Родственник', 'relative_phone' => '+7 705 621 8748',
            'pages' => [UploadedFile::fake()->image('1.jpg')]])
            ->assertSee('сохранено')->assertSee('value="'.$this->institution->id.'" selected', false)->assertSee('ждут отправки: 3');
    }
}
