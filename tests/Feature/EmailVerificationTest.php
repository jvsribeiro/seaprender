<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\Constraints\SeeInOrder;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_sends_the_confirmation_email(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'Ana Souza',
            'email' => 'ana@example.test',
            'password' => 'senha-de-teste-123',
            'password_confirmation' => 'senha-de-teste-123',
        ])->assertRedirect('/painel');

        Notification::assertSentToTimes(User::where('email', 'ana@example.test')->sole(), VerifyEmail::class, 1);
    }

    public function test_confirmation_email_greets_by_name_and_says_what_comes_after_the_link(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Ana Beatriz Souza']);

        $mail = (new VerifyEmail)->toMail($user);
        $html = (string) $mail->render();
        $link = $mail->viewData['url'];

        $this->assertSame('Confirme seu e-mail no ZeraFase', $mail->subject);
        $this->assertStringContainsString('/email/verify/'.$user->id.'/', $link);
        $this->assertThat([
            'images/logo.png',
            'Olá, Ana!',
            'Falta só um passo para começar a sua primeira fase no ZeraFase: confirme que este e-mail é seu.',
            'href="'.e($link).'" class="button button-primary"',
            'Confirmar e-mail',
            'Depois de confirmar:',
            'procure a sua turma no ZeraFase e peça para entrar.',
            'O link vale por 60 minutos. Se ele expirar, entre no ZeraFase e peça um novo.',
            'Se você não criou uma conta, ignore este e-mail.',
            'Até a próxima fase,',
            'Equipe ZeraFase',
            'Se o botão não funcionar, copie e cole este endereço no navegador:',
            'Toda aula é uma fase nova.',
            '© '.now()->year.' ZeraFase · Todos os direitos reservados.',
        ], new SeeInOrder($html));
    }

    public function test_unconfirmed_account_only_reaches_the_confirmation_page(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'ana@example.test']);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('classrooms.index'))->assertRedirect(route('verification.notice'));
        $this->get(route('classrooms.browse'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Confirme seu e-mail')
            ->assertSee('ana@example.test')
            ->assertSee('Reenviar e-mail');
    }

    public function test_link_from_the_email_confirms_the_account_and_opens_the_dashboard(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Davi Rocha']);
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $response = $this->actingAs($user)->get($link);

        $response->assertRedirect(route('dashboard'))
            ->assertSessionHas('toast', 'E-mail confirmado. Boas-vindas ao ZeraFase!')
            ->assertSessionHas('entrance', 'Davi');
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['Fase iniciada!', 'Boas-vindas, Davi!']);
    }

    public function test_link_for_another_address_does_not_confirm_the_account(): void
    {
        $user = User::factory()->unverified()->create();
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('outra@example.test')]);

        $response = $this->actingAs($user)->get($link);

        $response->assertForbidden();
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_expired_link_does_not_confirm_the_account(): void
    {
        $user = User::factory()->unverified()->create();
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->travel(2)->hours();

        $response = $this->actingAs($user)->get($link);

        $response->assertForbidden();
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_confirmation_email_can_be_sent_again(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->from(route('verification.notice'))->post(route('verification.send'));

        $response->assertRedirect(route('verification.notice'))->assertSessionHas('status', 'verification-link-sent');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $this->get(route('verification.notice'))->assertSee('Enviamos um novo link. Confira também a caixa de spam.');
    }

    public function test_new_password_from_the_emailed_link_also_confirms_the_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->post(route('password.email'), ['email' => $user->email]);
        $token = Notification::sent($user, ResetPassword::class)->sole()->token;

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'nova-senha-de-teste',
            'password_confirmation' => 'nova-senha-de-teste',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_accounts_created_before_the_confirmation_keep_their_access(): void
    {
        $user = User::factory()->unverified()->create();
        $migration = require database_path('migrations/2026_12_14_120245_mark_existing_users_as_verified.php');

        $migration->up();

        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }
}
