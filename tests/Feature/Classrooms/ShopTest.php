<?php

namespace Tests\Feature\Classrooms;

use App\Actions\Classrooms\ManageRewards;
use App\Livewire\Classrooms\GivePoints;
use App\Livewire\Classrooms\Shop;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Notifications\ClassroomNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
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

        $givePoints = Livewire::actingAs($teacher)->test(GivePoints::class, ['classroom' => $classroom]);
        $awardOperation = $givePoints->get('operationId');
        $givePoints->set('selectedStudents', [(string) $student->id])->set('customPoints', '50')
            ->set('customReason', 'Ajudou no exercício de HTML')->call('awardCustom')->assertHasNoErrors();

        Livewire::actingAs($teacher)->test(Shop::class, ['classroom' => $classroom])
            ->set('rewardTitle', 'Adesivo pixel')->set('cost', '30')->set('stock', '1')
            ->call('createReward')->assertHasNoErrors()
            ->call('setShopOpen', true)->assertHasNoErrors();

        app(ManageRewards::class)->award($teacher, $classroom, $student->id, 50, 'Ajudou no exercício de HTML', $awardOperation);

        $rewardId = DB::table('classroom_rewards')->sole()->id;
        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->assertSee('50 SenaCoins')->call('redeem', $rewardId)->assertHasNoErrors()
            ->assertSee('20 SenaCoins')->assertSee('Aguardando entrega');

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
        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])->assertSee('50 SenaCoins');

        Livewire::test(Shop::class, ['classroom' => $classroom])->call('redeem', $rewardId)->assertSee('20 SenaCoins');
        $deliveredId = DB::table('reward_redemptions')->where('status', 'pending')->sole()->id;
        Livewire::actingAs($teacher)->test(Shop::class, ['classroom' => $classroom])
            ->call('settle', $deliveredId, true)->assertSee('Entregue')
            ->call('settle', $deliveredId, false)->assertSee('Entregue');

        $this->assertDatabaseHas('classroom_rewards', ['id' => $rewardId, 'stock' => 0]);
        $this->assertDatabaseHas('reward_redemptions', ['id' => $deliveredId, 'status' => 'delivered']);
        $this->assertDatabaseCount('classroom_point_entries', 4);
    }

    public function test_points_redemptions_and_deliveries_ring_the_bell(): void
    {
        Notification::fake();
        $classroom = Classroom::factory()->create(['shop_open' => true]);
        [$student, $classmate] = Enrollment::factory()->for($classroom)->count(2)->create()->pluck('user')->all();
        $teacher = $classroom->teacher;
        $rewards = app(ManageRewards::class);

        $rewards->award($teacher, $classroom, $student->id, 40, 'Ajudou a turma', (string) Str::uuid());
        $rewards->awardMany($teacher, $classroom, [$student->id, $classmate->id], 5, 'Participou', (string) Str::uuid());
        $rewards->create($teacher, $classroom, ['title' => 'Adesivo', 'description' => null, 'cost' => 30, 'stock' => 2]);
        $rewards->redeem($student, $classroom, DB::table('classroom_rewards')->sole()->id, (string) Str::uuid());
        $rewards->settle($teacher, $classroom, DB::table('reward_redemptions')->sole()->id, false);

        Notification::assertSentToTimes($student, ClassroomNotice::class, 3);
        Notification::assertSentTo($student, ClassroomNotice::class, fn (ClassroomNotice $notice): bool => $notice->title === '+40 SenaCoins' && $notice->body === 'Ajudou a turma');
        Notification::assertSentTo($classmate, ClassroomNotice::class, fn (ClassroomNotice $notice): bool => $notice->title === '+5 SenaCoins');
        Notification::assertSentTo($teacher, ClassroomNotice::class, fn (ClassroomNotice $notice): bool => $notice->kind === ClassroomNotice::REDEMPTION && str_contains($notice->body, $student->name));
        Notification::assertSentTo($student, ClassroomNotice::class, fn (ClassroomNotice $notice): bool => $notice->title === 'Resgate cancelado' && str_contains($notice->body, '30 SenaCoins voltaram'));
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
            ->call('redeem', $ownReward)->assertHasErrors(['shop'])->assertSee('Seu saldo de SenaCoins é insuficiente');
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
            ->assertSee('Adesivo')->assertSee('40 SenaCoins')->assertSee('Resgate fechado por enquanto.')
            ->call('setShopOpen', true)->assertForbidden();

        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->call('redeem', $rewardId)->assertHasErrors(['shop'])->assertSee('A lojinha está fechada.');
        $this->assertDatabaseCount('reward_redemptions', 0);

        Livewire::actingAs($classroom->teacher)->test(Shop::class, ['classroom' => $classroom])
            ->assertSee('Fechados')->call('setShopOpen', true)->assertSee('Liberados');
        $this->assertDatabaseHas('audit_logs', ['action' => 'reward.shop_opened', 'classroom_id' => $classroom->id]);

        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->call('redeem', $rewardId)->assertHasNoErrors()->assertSee('30 SenaCoins');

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

        $shop = Livewire::actingAs($classroom->teacher)->test(GivePoints::class, ['classroom' => $classroom])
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
        Livewire::actingAs($ana)->test(GivePoints::class, ['classroom' => $classroom])->assertForbidden();
        $this->assertSame(5, (int) DB::table('classroom_point_entries')->where('user_id', $ana->id)->sum('amount'));
    }

    public function test_teacher_gives_another_value_to_the_student_picked_in_the_list(): void
    {
        $classroom = Classroom::factory()->create();
        [$student, $classmate] = Enrollment::factory()->for($classroom)->count(2)->create()->pluck('user')->all();

        Livewire::actingAs($classroom->teacher)->test(GivePoints::class, ['classroom' => $classroom])
            ->set('selectedStudents', [(string) $classmate->id])
            ->dispatch('give-points-to', studentId: $student->id)
            ->assertSet('selectedStudents', [(string) $student->id])
            ->set('customPoints', '0')->call('awardCustom')
            ->assertHasErrors(['customPoints' => 'between', 'customReason' => 'required'])
            ->set('customPoints', '7')->set('customReason', 'Ajudou um colega')->call('awardCustom')
            ->assertHasNoErrors()->assertSet('customPoints', '');

        $this->assertDatabaseHas('classroom_point_entries', ['user_id' => $student->id, 'amount' => 7, 'reason' => 'Ajudou um colega']);
        $this->assertDatabaseMissing('classroom_point_entries', ['user_id' => $classmate->id]);
    }

    public function test_dar_pontos_opens_from_the_classroom_page_of_a_running_class_only(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;
        $closed = Classroom::factory()->archived()->create();

        $this->actingAs($classroom->teacher)->get(route('classrooms.show', [$classroom, 'aba' => 'alunos']))
            ->assertOk()->assertSeeHtml('open-give-points')->assertSeeText('Dar SenaCoins para '.$student->name);
        $this->actingAs($student)->get(route('classrooms.show', $classroom))
            ->assertOk()->assertDontSeeHtml('open-give-points');
        $this->actingAs($closed->teacher)->get(route('classrooms.show', $closed))
            ->assertOk()->assertDontSeeHtml('open-give-points');
    }

    public function test_teacher_edits_ready_made_reasons_and_default_point_values(): void
    {
        $classroom = Classroom::factory()->create();
        $student = Enrollment::factory()->for($classroom)->create()->user;

        Livewire::actingAs($classroom->teacher)->test(GivePoints::class, ['classroom' => $classroom])
            ->set('presetLabel', 'Trouxe o material')->set('presetPoints', '3')->call('addPreset')->assertHasNoErrors()
            ->call('removePreset', 0);

        Livewire::actingAs($classroom->teacher)->test(Shop::class, ['classroom' => $classroom])
            ->set('rules.quiz_completed', '25')->set('rules.poll_voted', '0')->set('rules.live_first', '5000')
            ->call('saveRules')->assertHasErrors(['rules.live_first'])
            ->set('rules.live_first', '7')->call('saveRules')->assertHasNoErrors();

        $classroom->refresh();
        $this->assertNotContains('Participou da aula', array_column($classroom->pointPresets(), 'label'));
        $this->assertContains('Trouxe o material', array_column($classroom->pointPresets(), 'label'));
        $this->assertSame(25, $classroom->pointRules()['quiz_completed']);
        $this->assertSame(0, $classroom->pointRules()['poll_voted']);
        $this->assertSame(7, $classroom->pointRules()['live_first']);

        Livewire::actingAs($student)->test(Shop::class, ['classroom' => $classroom])
            ->assertSee('Respondeu um quiz')->assertDontSee('Votou em uma votação')
            ->set('rules.quiz_completed', '999')->call('saveRules')->assertForbidden();
        Livewire::actingAs($student)->test(GivePoints::class, ['classroom' => $classroom])->assertForbidden();

        $this->assertSame(25, $classroom->refresh()->pointRules()['quiz_completed']);
    }
}
