<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Domain\Support\SupportTicketStatus;
use App\Livewire\Public\Support\AccountSupportTicketThread;
use App\Livewire\Public\Support\SupportTicketForm;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SupportLocalizationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('locales')]
    public function test_guest_page_translates_its_header_fields_categories_and_helpers(
        string $locale,
        string $subject,
        string $create,
        string $general,
    ): void {
        $this->withoutVite();
        $this->get('/'.$locale.'/support')->assertOk()
            ->assertSee($subject)->assertSee($create)->assertSee($general)
            ->assertSee(__('Optional Game Position'))
            ->assertDontSee('Create a support ticket for account issues, verification help, or general assistance.')
            ->assertDontSee('Stored in the app database only.')
            ->assertDontSee('Password-security reports from dedicated email links');
    }

    public function test_brazilian_form_validation_and_success_feedback_are_localized(): void
    {
        app()->setLocale('br');
        $component = Livewire::test(SupportTicketForm::class)->call('submit')
            ->assertHasErrors(['subject', 'messageBody', 'contactEmail'])
            ->assertSee('O campo Assunto é obrigatório.')
            ->assertSee('Informe um email de contato para abrir um chamado sem entrar na conta.');

        $component->set('contactEmail', 'support-localization@example.com')
            ->set('subject', 'Preciso de ajuda')
            ->set('messageBody', 'Preciso de ajuda para acessar minha conta.')
            ->call('submit')->assertHasNoErrors()
            ->assertSee('Recebemos seu chamado.')
            ->assertSee('Referência:')
            ->assertSee('Guarde este número de referência.');
    }

    public function test_brazilian_account_form_translates_attachment_and_account_email_helpers(): void
    {
        $this->actingAs(User::factory()->create());
        app()->setLocale('br');
        Livewire::test(SupportTicketForm::class, ['mode' => 'account'])
            ->assertSee('Este email é o da sua conta e não pode ser alterado aqui.')
            ->assertSee('Capturas de tela')
            ->assertSee('Abrir chamado');
    }

    #[DataProvider('accountLocales')]
    public function test_account_support_pages_and_reply_validation_use_the_route_locale(
        string $locale,
        string $title,
        string $empty,
        string $create,
        string $activity,
        string $status,
        string $reply,
        string $required,
    ): void {
        $this->withoutVite();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $url = '/'.$locale.'/account/support';
        $this->get($url)->assertOk()->assertSee($title)->assertSee($empty)->assertDontSee('My Support Tickets');

        $ticket = SupportTicket::factory()->create(['public_user_id' => $owner->id,
            'status' => SupportTicketStatus::WaitingUser, 'last_activity_at' => now()->subMinutes(5)]);
        $this->get($url)->assertOk()->assertSee($status)->assertSee($activity)->assertSee('5 minut')
            ->assertDontSee('5 minutes ago')->assertDontSee('Waiting User');
        $this->get($url.'/create')->assertOk()->assertSee($create)->assertDontSee('Create Support Ticket');
        $this->get($url.'/'.$ticket->getKey())->assertOk()->assertSee($reply)->assertDontSee('Send Reply');

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->call('reply')->assertHasErrors('body')->assertSee($required);
    }

    /** @return iterable<string, array{string, string, string, string, string, string, string, string}> */
    public static function accountLocales(): iterable
    {
        yield 'Polish' => ['pl', 'Moje zgłoszenia do wsparcia', 'Nie masz jeszcze zgłoszeń z tego konta.',
            'Utwórz zgłoszenie', 'Ostatnia aktywność', 'Oczekuje na Twoją odpowiedź', 'Wyślij odpowiedź',
            'Pole Wiadomość jest wymagane.'];
        yield 'Brazilian Portuguese' => ['br', 'Meus chamados de suporte', 'Você ainda não abriu chamados nesta conta.',
            'Abrir chamado de suporte', 'Última atividade', 'Aguardando sua resposta', 'Enviar resposta',
            'O campo Mensagem é obrigatório.'];
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function locales(): iterable
    {
        yield 'Brazilian Portuguese' => ['br', 'Assunto', 'Abrir chamado', 'Suporte geral'];
        yield 'Polish' => ['pl', 'Temat', 'Utwórz zgłoszenie', 'Pomoc ogólna'];
    }
}
