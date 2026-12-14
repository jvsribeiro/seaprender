<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Classrooms\ManageRewards;
use App\Livewire\Classrooms\Shop;
use App\Models\Classroom;
use App\Models\Enrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_awards_points_and_cancelling_a_redemption_refunds_stock_and_balance_once(): void
    {
        $classroom = Classroom::factory()->create();
        [$student, $classmate] = Enrollment::factory()->for($classroom)->count(2)->create()->pluck('user')->all();
        $teacher = $classroom->teacher;

        $shop = Livewire::actingAs($teacher)->test(Shop::class, ['classroom' => $classroom]);
        $awardOperation = $shop->get('operationId');
        $shop->set('studentId', (string) $student->id)->set('points', '50')
            ->set('reason', 'Ajudou no exercício de HTML')->call('award')->assertHasNoErrors()
            ->set('rewardTitle', 'Adesivo pixel')->set('cost', '30')->set('stock', '1')
            ->call('createReward')->assertHasNoErrors()
            ->call('setShopOpen', true)->assertHasNoErrors();

        app(ManageRewards::class)->award($teacher, $classroom, $student->id, 50, 'Ajudou no exercício de HTML', $awardOperation);

        $rewardId = DB::table('classroom_rewards')->sole()->id;
        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->assertSee('50 pontos')->call('redeem', $rewardId)->assertHasNoErrors()
            ->assertSee('20 pontos')->assertSee('Aguardando entrega');

        $this->assertDatabaseHas('classroom_rewards', ['id' => $rewardId, 'stock' => 0]);
        $redemptionId = DB::table('reward_redemptions')->sole()->id;

        Livewire::actingAs($classmate)->test(Shop::class, ['classroom' => $classroom])
            ->assertDontSee('Ajudou no exercício de HTML')->assertDontSee('Aguardando entrega')
            ->call('settle', $redemptionId, true)->assertForbidden();

        Livewire::actingAs($teacher)->test(Shop::class, ['classroom' => $classroom])
            ->call('settle', $redemptionId, false)->assertSee('Cancelado')
            ->call('settle', $redemptionId, false)->assertHasNoErrors();

        $this->assertDatabaseHas('classroom_rewards', ['id' => $rewardId, 'stock' => 1]);
        $this->assertDatabaseCount('classroom_point_entries', 3);
        $this->assertDatabaseHas('classroom_point_entries', ['reward_redemption_id' => $redemptionId, 'amount' => 30]);
        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])->assertSee('50 pontos');

        Livewire::test(Shop::class, ['classroom' => $classroom])->call('redeem', $rewardId)->assertSee('20 pontos');
        $deliveredId = DB::table('reward_redemptions')->where('status', 'pending')->sole()->id;
        Livewire::actingAs($teacher)->test(Shop::class, ['classroom' => $classroom])
            ->call('settle', $deliveredId, true)->assertSee('Entregue')
            ->call('settle', $deliveredId, false)->assertSee('Entregue');

        $this->assertDatabaseHas('classroom_rewards', ['id' => $rewardId, 'stock' => 0]);
        $this->assertDatabaseHas('reward_redemptions', ['id' => $deliveredId, 'status' => 'delivered']);
        $this->assertDatabaseCount('classroom_point_entries', 4);
    }

    public function test_redemption_rejects_insufficient_balance_and_rewards_from_another_class(): void
    {
        $classroom = Classroom::factory()->create();
        $otherClassroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        foreach ([$classroom, $otherClassroom] as $owner) {
            Livewire::actingAs($owner->teacher)->test(Shop::class, ['classroom' => $owner])
                ->set('rewardTitle', 'Adesivo')->set('cost', '10')->set('stock', '1')
                ->call('createReward')->assertHasNoErrors()
                ->call('setShopOpen', true);
        }

        $ownReward = DB::table('classroom_rewards')->where('classroom_id', $classroom->id)->sole()->id;
        $otherReward = DB::table('classroom_rewards')->where('classroom_id', $otherClassroom->id)->sole()->id;

        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->call('redeem', $ownReward)->assertHasErrors(['shop'])->assertSee('Seu saldo de pontos é insuficiente');
        Livewire::test(Shop::class, ['classroom' => $classroom])->call('redeem', $otherReward)->assertStatus(404);

        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertDatabaseCount('classroom_point_entries', 0);
        $this->assertDatabaseHas('classroom_rewards', ['id' => $ownReward, 'stock' => 1]);
    }

    public function test_students_only_redeem_after_the_teacher_releases_the_shop(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $rewards = app(ManageRewards::class);
        $rewards->create($classroom->teacher, $classroom, ['title' => 'Adesivo', 'description' => null, 'cost' => 10, 'stock' => 5]);
        $rewards->award($classroom->teacher, $classroom, $student->id, 40, 'Participou', (string) Str::uuid());
        $rewardId = DB::table('classroom_rewards')->sole()->id;

        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->assertSee('Adesivo')->assertSee('40 pontos')->assertSee('Resgate fechado por enquanto.')
            ->call('setShopOpen', true)->assertForbidden();

        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->call('redeem', $rewardId)->assertHasErrors(['shop'])->assertSee('A lojinha está fechada.');
        $this->assertDatabaseCount('reward_redemptions', 0);

        Livewire::actingAs($classroom->teacher)->test(Shop::class, ['classroom' => $classroom])
            ->assertSee('Fechados')->call('setShopOpen', true)->assertSee('Liberados');
        $this->assertDatabaseHas('audit_logs', ['action' => 'reward.shop_opened', 'classroom_id' => $classroom->id]);

        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->call('redeem', $rewardId)->assertHasNoErrors()->assertSee('30 pontos');

        Livewire::actingAs($classroom->teacher)->test(Shop::class, ['classroom' => $classroom])->call('setShopOpen', false);
        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->call('redeem', $rewardId)->assertHasErrors(['shop']);
        $this->assertDatabaseCount('reward_redemptions', 1);
    }

    public function test_teacher_gives_a_ready_made_reason_to_several_students_with_one_click(): void
    {
        $classroom = Classroom::factory()->create();
        [$ana, $bia, $caio] = Enrollment::factory()->for($classroom)->count(3)->create()->pluck('user')->all();
        $outsider = Enrollment::factory()->create()->user;

        $shop = Livewire::actingAs($classroom->teacher)->test(Shop::class, ['classroom' => $classroom])
            ->assertSee('Participou da aula')
            ->call('awardPreset', 0)->assertHasErrors(['selectedStudents'])
            ->set('selectedStudents', [(string) $ana->id, (string) $outsider->id])
            ->call('awardPreset', 0)->assertHasErrors(['studentId']);
        $this->assertDatabaseCount('classroom_point_entries', 0);

        $operation = $shop->get('operationId');
        $shop->set('selectedStudents', [(string) $ana->id, (string) $bia->id])
            ->call('awardPreset', 0)->assertHasNoErrors()->assertSet('selectedStudents', []);
        app(ManageRewards::class)->awardMany($classroom->teacher, $classroom, [$ana->id, $bia->id], 5, 'Participou da aula', $operation);

        $this->assertSame(
            [$ana->id => 5, $bia->id => 5],
            DB::table('classroom_point_entries')->pluck('amount', 'user_id')->all(),
        );
        $this->assertDatabaseMissing('classroom_point_entries', ['user_id' => $caio->id]);

        $shop->call('awardPreset', 99)->assertNotFound();
        Livewire::actingAs($ana)->test(Shop::class, ['classroom' => $classroom])
            ->set('selectedStudents', [(string) $ana->id])->call('awardPreset', 0)->assertForbidden();
        $this->assertSame(5, (int) DB::table('classroom_point_entries')->where('user_id', $ana->id)->sum('amount'));
    }

    public function test_teacher_edits_ready_made_reasons_and_automatic_rules(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($classroom->teacher)->test(Shop::class, ['classroom' => $classroom])
            ->set('presetLabel', 'Trouxe o material')->set('presetPoints', '3')->call('addPreset')->assertHasNoErrors()
            ->call('removePreset', 0)
            ->set('rules.quiz_completed', '25')->set('rules.poll_voted', '0')->set('rules.quiz_perfect', '5000')
            ->call('saveRules')->assertHasErrors(['rules.quiz_perfect'])
            ->set('rules.quiz_perfect', '7')->call('saveRules')->assertHasNoErrors();

        $classroom->refresh();
        $this->assertNotContains('Participou da aula', array_column($classroom->pointPresets(), 'label'));
        $this->assertContains('Trouxe o material', array_column($classroom->pointPresets(), 'label'));
        $this->assertSame(25, $classroom->pointRules()['quiz_completed']);
        $this->assertSame(0, $classroom->pointRules()['poll_voted']);
        $this->assertSame(7, $classroom->pointRules()['quiz_perfect']);

        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->assertSee('Respondeu um quiz')->assertDontSee('Votou em uma votação')
            ->set('rules.quiz_completed', '999')->call('saveRules')->assertForbidden();
        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->set('presetLabel', 'Sou legal')->set('presetPoints', '1000')->call('addPreset')->assertForbidden();

        $this->assertSame(25, $classroom->refresh()->pointRules()['quiz_completed']);
    }
}
