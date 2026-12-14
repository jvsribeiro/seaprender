<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EntranceTransitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_right_password_opens_the_next_page_with_the_entrance_curtain_once(): void
    {
        $user = User::factory()->create(['name' => 'Ana Beatriz Souza']);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('entrance', 'Ana');

        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['Fase iniciada!', 'Boas-vindas, Ana!']);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Fase iniciada!');
    }

    public function test_wrong_password_goes_back_to_the_login_without_the_curtain(): void
    {
        $user = User::factory()->create();

        $this->from(route('login'))
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'senha-errada'])
            ->assertRedirect(route('login'))
            ->assertSessionMissing('entrance');
    }

    public function test_access_pages_close_the_curtain_only_on_login_and_sign_the_credits_discreetly(): void
    {
        $credits = '© '.now()->year.' ZeraFase · Todos os direitos reservados · Desenvolvido por João Ribeiro';

        $this->get(route('login'))->assertOk()
            ->assertSeeHtml('data-stage-transition')
            ->assertSeeHtml('data-loading-label="Entrando…"')
            ->assertSee($credits);

        $this->get(route('home'))->assertOk()
            ->assertDontSeeHtml('data-stage-transition')
            ->assertSeeInOrder(['Crie a conta', 'Confirme o e-mail', 'Peça para entrar na turma'])
            ->assertSee($credits);
    }
}
