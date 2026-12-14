<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The confirmation of the e-mail and the change of a temporary password hold for the actions of the components too,
 * not only for the pages: the browser can send any component action straight to the Livewire endpoint.
 */
class LivewireAccountGatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_unconfirmed_account_cannot_run_an_action_copied_from_another_account(): void
    {
        $classroom = Classroom::factory()->create();
        $snapshot = $this->snapshotOf($this->actingAs(User::factory()->create())->get(route('classrooms.browse')), 'classrooms.join-form');
        $unconfirmed = User::factory()->unverified()->create();

        $response = $this->actingAs($unconfirmed)->callAction($snapshot, 'join', ['code' => $classroom->enrollment_code]);

        $response->assertRedirect(route('verification.notice'));
        $this->assertDatabaseMissing('enrollments', ['user_id' => $unconfirmed->id]);
    }

    public function test_temporary_password_blocks_component_actions_until_it_is_changed(): void
    {
        $classroom = Classroom::factory()->create();
        $snapshot = $this->snapshotOf($this->actingAs(User::factory()->create())->get(route('classrooms.browse')), 'classrooms.join-form');
        $student = User::factory()->create(['must_change_password' => true]);

        $response = $this->actingAs($student)->callAction($snapshot, 'join', ['code' => $classroom->enrollment_code]);

        $response->assertRedirect(route('password.change'));
        $this->assertDatabaseMissing('enrollments', ['user_id' => $student->id]);
    }

    public function test_temporary_password_is_replaced_through_the_component_of_its_page(): void
    {
        $student = User::factory()->create(['must_change_password' => true]);
        $snapshot = $this->snapshotOf($this->actingAs($student)->get(route('password.change')), 'account.change-password');

        $response = $this->callAction($snapshot, 'save', [
            'password' => 'minha-senha-nova-123',
            'password_confirmation' => 'minha-senha-nova-123',
        ]);

        $response->assertOk();
        $this->assertFalse($student->refresh()->must_change_password);
        $this->assertTrue(Hash::check('minha-senha-nova-123', $student->password));
    }

    /**
     * The state of a component exactly as the page handed it to the browser.
     */
    private function snapshotOf(TestResponse $page, string $component): string
    {
        $page->assertOk();
        preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $matches);

        $snapshot = collect($matches[1])
            ->map(fn (string $attribute): string => html_entity_decode($attribute, ENT_QUOTES | ENT_HTML5))
            ->first(fn (string $snapshot): bool => (json_decode($snapshot, true)['memo']['name'] ?? null) === $component);

        $this->assertNotNull($snapshot, "A página não tem o componente {$component}.");

        return $snapshot;
    }

    /**
     * Send one action to the Livewire endpoint with the headers of the browser, which accepts any content type.
     *
     * @param  array<string, mixed>  $updates
     */
    private function callAction(string $snapshot, string $method, array $updates = []): TestResponse
    {
        return $this->json('POST', Livewire::getUpdateUri(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => $updates,
                'calls' => [['path' => '', 'method' => $method, 'params' => []]],
            ]],
        ], ['Accept' => '*/*', 'X-Livewire' => '1']);
    }
}
