<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Prisoner;
use App\Models\User;
use App\Services\PrisonerAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecipientTypoTest extends TestCase
{
    use RefreshDatabase;

    public function test_name_with_one_or_two_wrong_letters_finds_the_single_similar_person(): void
    {
        $inst = Institution::create(['name' => 'Учреждение 48', 'city' => 'Караганда', 'is_active' => true]);
        $make = fn (string $n) => Prisoner::create(['full_name' => $n, 'institution_id' => $inst->id, 'condition' => 'ordinary', 'parcel_code' => strtoupper(Str::random(24))]);
        $sakiev = $make('Сакиев Равиль Магамедович');
        $make('Иванов Иван Иванович');
        $make('Иванов Иван Иванавич');
        $accounts = app(PrisonerAccounts::class);
        $find = fn (string $n) => $accounts->recipientByName($inst->id, $n)->pluck('id')->all();

        $this->assertSame([$sakiev->id], $find('Сакиев Равиль Магомедович'));
        $this->assertSame([$sakiev->id], $find('сакиев равиль магомедавич'));
        $this->assertSame([$sakiev->id], $find('Сакиев Равиль Магомеддович'));
        $this->assertSame([], $find('Сакиев Равиль Мухаммедович'));
        // Только частые путаницы: и/о, у/о не прощаются.
        $vilkov = $make('Вилков Александр Николаевич');
        $volkov = $make('Волков Александр Николаевич');
        $this->assertSame([$vilkov->id], $find('Вилков Александр Николаевич'));
        $this->assertSame([], $find('Вулков Александр Николаевич'));
        $this->assertSame([$volkov->id], $find('Валков Александр Никалаевич'));
        $this->assertSame([], $find('Сакиев Равиль Магумедович'));
        // Казахские буквы на планшете = русские в списке, и наоборот.
        $gani = $make('Сайдулла Гани');
        $this->assertSame([$gani->id], $find('Сайдулла Ғани'));
        $kuan = $make('Қуанышбек Әділұлы Серікұлы');
        $this->assertSame([$kuan->id], $find('Куанышбек Адилулы Серикулы'));
        $this->assertSame([$kuan->id], $find('Қуанышбек Әділұлы Серікұлы'));
        $this->assertSame([], $find('Сакиев Равиль'));
        $this->assertSame([], $find('Bакиев Равиль Магамедович'));
        // Точное совпадение важнее похожих; двое похожих — оба (сайт попросит написать в WhatsApp).
        $this->assertCount(1, $find('Иванов Иван Иванович'));
        $this->assertCount(2, $find('Иванов Иван Иваннович'));
        $this->assertCount(2, $find('Иванов Иван Иванавичь'));

    }

    public function test_admin_short_link_leads_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create())->get('/admin')->assertRedirect('/admin/orders');
    }
}
