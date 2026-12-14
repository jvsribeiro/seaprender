<?php

namespace Tests\Feature;

use App\Actions\Settings\SetEmailConfirmation;
use App\Livewire\Admin\Users;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\EmailConfirmation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class EmailConfirmationSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_turns_the_email_confirmation_off_and_on_again_from_the_users_page(): void
    {
        $admin = User::factory()->admin()->create();

        $page = Livewire::actingAs($admin)->test(Users::class)
            ->assertSeeInOrder([
                'Confirmação de e-mail no cadastro',
                'Ligada: quem cria conta precisa clicar no link que chega no e-mail antes de entrar.',
                'Desligar a confirmação',
            ])
            ->call('setEmailConfirmation', false)
            ->call('setEmailConfirmation', false)
            ->assertDispatched('toast', message: 'Confirmação de e-mail desligada. Quem criar conta entra direto.')
            ->assertSeeHtmlInOrder(['Desligada: quem cria conta entra direto, sem receber e-mail.', 'Ligar a confirmação']);

        $this->assertFalse(EmailConfirmation::required());

        $page->call('setEmailConfirmation', true)
            ->assertDispatched('toast', message: 'Confirmação de e-mail ligada. Quem criar conta precisa clicar no link do e-mail.')
            ->assertSeeHtmlInOrder(['Ligada: quem cria conta precisa clicar no link que chega no e-mail antes de entrar.', 'Desligar a confirmação']);

        $this->assertTrue(EmailConfirmation::required());
        $this->assertSame(
            ['settings.email_confirmation_off', 'settings.email_confirmation_on'],
            AuditLog::query()->where('actor_id', $admin->id)->orderBy('id')->pluck('action')->all(),
        );

        $this->actingAs($admin)->get(route('admin.audit'))->assertOk()
            ->assertSee('Desligou a confirmação de e-mail')
            ->assertSee('Ligou a confirmação de e-mail');
    }

    public function test_new_account_enters_right_away_and_gets_no_email_while_the_confirmation_is_off(): void
    {
        Notification::fake();
        $this->turnEmailConfirmation(false);

        $this->get(route('home'))->assertOk()
            ->assertSeeHtml('<span>1</span> Crie a conta')
            ->assertSeeHtml('<span>2</span> Peça para entrar na turma')
            ->assertDontSee('Confirme o e-mail')
            ->assertSeeHtml('data-stage-transition');

        $this->post(route('register.store'), [
            'name' => 'Davi Rocha',
            'email' => 'davi@example.test',
            'password' => 'senha-de-teste-123',
            'password_confirmation' => 'senha-de-teste-123',
        ])->assertRedirect(route('dashboard'))->assertSessionHas('entrance', 'Davi');

        $this->assertTrue(User::query()->where('email', 'davi@example.test')->sole()->hasVerifiedEmail());
        Notification::assertNothingSent();

        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['Fase iniciada!', 'Boas-vindas, Davi!']);
    }

    public function test_account_waiting_for_the_link_enters_while_the_confirmation_is_off_and_waits_again_when_it_is_back_on(): void
    {
        $this->actingAs(User::factory()->unverified()->create());

        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));

        $this->turnEmailConfirmation(false);
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('verification.notice'))->assertRedirect(route('dashboard'));

        $this->turnEmailConfirmation(true);
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('Confirme seu e-mail');
    }

    public function test_only_the_admin_turns_the_email_confirmation_on_or_off(): void
    {
        foreach ([User::factory()->teacher()->create(), User::factory()->create()] as $user) {
            try {
                app(SetEmailConfirmation::class)->handle($user, false);
                $this->fail('Only the admin may change the e-mail confirmation.');
            } catch (AuthorizationException) {
                // Refused, as expected.
            }
        }

        $this->assertTrue(EmailConfirmation::required());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'settings.email_confirmation_off']);
    }

    private function turnEmailConfirmation(bool $required): void
    {
        $admin = User::query()->firstWhere('email', 'admin@example.test')
            ?? User::factory()->admin()->create(['email' => 'admin@example.test']);

        app(SetEmailConfirmation::class)->handle($admin, $required);
    }
}
