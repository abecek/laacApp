<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\ItemShop\Payments\PointCheckoutQuote;
use App\Application\ItemShop\Payments\PointPaymentGateway;
use App\Application\ItemShop\Payments\PointPaymentReversal;
use App\Application\ItemShop\Payments\PointPaymentSnapshot;
use App\Application\ItemShop\Payments\ReadPointPaymentStatistics;
use App\Application\ItemShop\Payments\ReconcilePointPayment;
use App\Application\ItemShop\Payments\RestoreWonPointPayment;
use App\Application\ItemShop\Payments\SettlePointPayment;
use App\Application\ItemShop\Payments\StartPointCheckout;
use App\Application\ItemShop\Payments\Stripe\ProcessStripePaymentEvent;
use App\Application\ItemShop\Payments\Stripe\StripeCheckoutApi;
use App\Application\ItemShop\ShopPoints;
use App\Application\ItemShop\ShopPurchaseAccess;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\ItemShop\GatewayDisputeStatus;
use App\Domain\ItemShop\GatewayPaymentStatus;
use App\Domain\ItemShop\PointPaymentState;
use App\Jobs\ItemShop\ProcessPointPaymentJob;
use App\Jobs\ItemShop\Stripe\ProcessStripeWebhookJob;
use App\Models\ItemShop\ShopPointPack;
use App\Models\ItemShop\ShopPointPayment;
use App\Models\ItemShop\ShopPointPaymentEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Tests\TestCase;

final class PointPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private ShopPointPack $pack;

    private string $stripeLogPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->stripeLogPath = sys_get_temp_dir().'/laac-stripe-'.Str::uuid().'.log';
        config([
            'logging.channels.stripe_operations.path' => $this->stripeLogPath,
            'logging.channels.stripe_operations.level' => 'warning',
            'item-shop.enabled' => true,
            'item-shop.payments.stripe.enabled' => true,
            'item-shop.payments.stripe.mode' => 'sandbox',
            'item-shop.payments.stripe.sandbox_key' => 'sk_test_fake',
            'item-shop.payments.stripe.sandbox_webhook_secret' => 'whsec_sandbox_fake',
            'item-shop.payments.stripe.live_key' => 'sk_live_fake',
            'item-shop.payments.stripe.live_webhook_secret' => 'whsec_live_fake',
            'item-shop.payments.stripe.sandbox_wallet' => false,
        ]);
        $this->buyer = User::factory()->create();
        $this->pack = ShopPointPack::query()->create([
            'name' => 'Starter top-up',
            'points' => 100,
            'amount' => 1950,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->stripeLogPath) && is_file($this->stripeLogPath)) {
            unlink($this->stripeLogPath);
        }

        parent::tearDown();
    }

    public function test_both_themes_render_packs_and_keep_the_payment_actions_in_order(): void
    {
        config(['item-shop.currency_name' => 'ducats']);
        $actions = ['Buy Ducats', 'Ducats purchases', 'Shopping history'];

        foreach (['main', 'harbor'] as $theme) {
            config(['themes.public.active' => $theme]);
            $this->actingAs($this->buyer)->get('/account')->assertOk()
                ->assertSee('data-public-theme="'.$theme.'"', false)
                ->assertSeeTextInOrder($actions);
            $this->get('/shop')->assertOk()->assertSeeTextInOrder($actions);
            $this->get('/shop/points')->assertOk()->assertSee('data-public-theme="'.$theme.'"', false)
                ->assertSeeTextInOrder(['Buy Ducats', 'Starter top-up', '19.50 PLN', 'Continue to Stripe']);
        }

        config(['item-shop.payments.stripe.enabled' => false]);
        $this->get('/account')->assertDontSeeText('Buy Ducats');
        $this->get('/shop/points')->assertNotFound();
        $this->get('/account/point-purchases')->assertOk();
    }

    public function test_point_purchase_history_keeps_eight_payments_per_page_even_after_checkout(): void
    {
        $this->actingAs($this->buyer);
        $selected = $this->makePayment('sandbox', false);
        $selected->update(['pack_name' => 'Payment sample 1', 'created_at' => now()->subMinute()]);

        for ($number = 2; $number <= 9; $number++) {
            $selected->replicate()->fill([
                'id' => (string) Str::ulid(),
                'checkout_key' => (string) Str::uuid(),
                'pack_name' => 'Payment sample '.$number,
                'provider_session_id' => null,
                'created_at' => now()->addSeconds($number),
            ])->save();
        }

        $history = '/account/point-purchases';
        $latest = array_map(fn (int $number): string => 'Payment sample '.$number, range(9, 2));
        $this->get($history)->assertOk()
            ->assertSeeTextInOrder($latest)
            ->assertDontSeeText('Payment sample 1')
            ->assertSee($history.'?page=2" rel="next"', false);
        $this->get($history.'?page=2')->assertOk()
            ->assertSeeText('Payment sample 1')
            ->assertDontSeeText('Payment sample 2');

        $returned = $history.'?payment='.$selected->id.'&checkout=cancelled';
        $this->get($returned)->assertOk()
            ->assertSeeTextInOrder(['Payment sample 1', ...array_slice($latest, 0, 7)])
            ->assertDontSeeText('Payment sample 2')
            ->assertSee(e($returned.'&page=2').'" rel="next"', false);
        $this->get($returned.'&page=2')->assertOk()
            ->assertSeeText('Payment sample 2')
            ->assertDontSeeText('Payment sample 1')
            ->assertDontSeeText('Payment sample 3');
    }

    public function test_checkout_verifies_quote_and_replays_the_same_local_payment_key(): void
    {
        $gateway = $this->createMock(StripeCheckoutApi::class);
        $gateway->expects($this->exactly(2))->method('checkout')
            ->willReturn(['id' => 'cs_test_checkout', 'url' => 'https://checkout.stripe.com/example']);
        $this->app->instance(StripeCheckoutApi::class, $gateway);
        $key = (string) Str::uuid();
        $request = [
            'checkout_key' => $key, 'gateway' => 'stripe', 'mode' => 'sandbox',
            'amount' => 1950, 'points' => 100, 'currency' => 'pln',
        ];
        $url = '/shop/points/'.$this->pack->id;
        $this->actingAs($this->buyer)->post($url, [...$request, 'amount' => 2000])->assertSessionHasErrors('payment');
        $this->post($url, [...$request, 'mode' => 'live'])->assertSessionHasErrors('payment');
        $this->post($url, [...$request, 'currency' => 'brl'])->assertSessionHasErrors('payment');
        $this->post($url, $request)->assertRedirect('https://checkout.stripe.com/example');
        $this->post($url, $request)->assertRedirect('https://checkout.stripe.com/example');
        $payment = ShopPointPayment::query()->sole();
        $this->assertSame('sandbox', $payment->mode);
        $this->assertSame('stripe', $payment->gateway);
        $this->assertSame(1950, $payment->amount);
        $this->assertSame($this->buyer->id, $payment->user_id);
        $this->assertSame(2, $payment->events()->count());
        $return = '/account/point-purchases?payment='.$payment->id;
        $this->get($return.'&checkout=cancelled')->assertOk()->assertSeeText($payment->id);
        $this->actingAs(User::factory()->create())->get($return)->assertOk()->assertDontSeeText($payment->id);
        $this->assertSame(0, app(ShopPoints::class)->getBalance($this->buyer->id)['available']);
    }

    public function test_suspended_buyer_cannot_start_points_checkout_and_sees_the_reason(): void
    {
        $stripe = $this->createMock(StripeCheckoutApi::class);
        $stripe->expects($this->never())->method('checkout');
        $this->app->instance(StripeCheckoutApi::class, $stripe);

        $key = (string) Str::uuid();
        $quote = new PointCheckoutQuote($key, 'stripe', 'sandbox', 1950, 100, 'pln');
        User::query()->whereKey($this->buyer->id)->update(['status' => PublicUserStatus::Suspended->value]);

        try {
            app(StartPointCheckout::class)->start($this->buyer, $this->pack->id, $quote);
            $this->fail('Checkout must recheck the buyer when an in-flight request has an old account status.');
        } catch (ValidationException $exception) {
            $this->assertSame([ShopPurchaseAccess::SUSPENDED_MESSAGE], $exception->errors()['payment']);
        }

        $this->actingAs($this->buyer->refresh())->post('/pl/shop/points/'.$this->pack->id, [
            'checkout_key' => $key, 'gateway' => 'stripe', 'mode' => 'sandbox',
            'amount' => 1950, 'points' => 100, 'currency' => 'pln',
        ])->assertRedirect('/pl/login')->assertSessionHas('error', ShopPurchaseAccess::SUSPENDED_MESSAGE);
        $this->get('/pl/login')->assertOk()->assertSeeText(
            'Twoje konto jest zawieszone. Nie możesz kupować punktów ani przedmiotów w sklepie.',
        );
        $this->assertGuest('web');
        $this->assertDatabaseCount('shop_point_payments', 0);
    }

    public function test_checkout_return_reconciles_paid_sandbox_purchase_without_a_webhook(): void
    {
        config(['item-shop.currency_name' => 'ducats']);
        $payment = $this->makePayment('sandbox', false);
        $unopened = $this->makePayment('live', true);
        $unopened->update(['provider_session_id' => null]);
        $gateway = $this->createMock(StripeCheckoutApi::class);
        $gateway->expects($this->once())->method('inspect')->willReturn($this->snapshot($payment));
        $this->app->instance(StripeCheckoutApi::class, $gateway);
        $return = '/account/point-purchases?payment='.$payment->id;

        $this->actingAs(User::factory()->create())->get($return)->assertOk()->assertDontSeeText($payment->id);
        $this->actingAs($this->buyer)->get($return.'&checkout=cancelled')->assertOk()
            ->assertSeeText('Awaiting payment confirmation')->assertDontSeeText('Test payment confirmed');
        $this->get($return)->assertOk()->assertSeeText('Ducats purchases')
            ->assertSeeText('Test payment confirmed')->assertSeeText('Checkout not started');
        $this->get($return)->assertOk()->assertSeeText('Test payment confirmed');
        $this->assertSame(PointPaymentState::Credited, $payment->refresh()->state);
        $this->assertDatabaseCount('shop_point_entries', 0);
    }

    public function test_new_checkout_uses_the_buyer_profile_country_and_keeps_existing_payments_accessible(): void
    {
        config(['item-shop.currency_name' => 'ducats']);
        $this->buyer->update(['country_code' => null]);
        $this->actingAs($this->buyer)->get('/shop/points')->assertOk()->assertSeeText('Continue to Stripe');

        config(['item-shop.payments.stripe.countries' => ['PL', 'BR']]);
        $existing = $this->makePayment('sandbox', false);
        $request = [
            'checkout_key' => (string) Str::uuid(), 'gateway' => 'stripe', 'mode' => 'sandbox',
            'amount' => 1950, 'points' => 100, 'currency' => 'pln', 'country_code' => 'PL',
        ];
        $url = '/shop/points/'.$this->pack->id;
        foreach ([null, 'DE'] as $country) {
            $this->buyer->update(['country_code' => $country]);
            $this->get('/account')->assertOk()->assertDontSeeText('Buy Ducats');
            $this->get('/shop')->assertOk()->assertDontSeeText('Buy Ducats');
            $this->get('/shop/points')->assertNotFound();
            $this->post($url, $request)->assertSessionHasErrors('payment');
        }
        $this->assertDatabaseCount('shop_point_payments', 1);

        $stripe = $this->createMock(StripeCheckoutApi::class);
        $stripe->expects($this->once())->method('checkout')
            ->willReturn(['id' => 'cs_allowed_country', 'url' => 'https://checkout.stripe.com/example']);
        $stripe->expects($this->once())->method('inspect')->willReturn($this->snapshot($existing));
        $this->app->instance(StripeCheckoutApi::class, $stripe);

        $this->get('/account/point-purchases?payment='.$existing->id)->assertOk()
            ->assertSeeText('Test payment confirmed');
        $this->buyer->update(['country_code' => 'BR']);
        $this->get('/account')->assertOk()->assertSeeText('Buy Ducats');
        $this->get('/shop/points')->assertOk()->assertSeeText('Continue to Stripe');
        $this->post($url, $request)->assertRedirect('https://checkout.stripe.com/example');
    }

    public function test_two_gateways_share_checkout_and_settlement_using_the_saved_provider(): void
    {
        $stripePayment = $this->makePayment('sandbox', false);
        $stripe = $this->createMock(StripeCheckoutApi::class);
        $stripe->expects($this->never())->method('checkout');
        $stripe->expects($this->never())->method('inspect');
        $this->app->instance(StripeCheckoutApi::class, $stripe);

        $alternate = $this->createMock(PointPaymentGateway::class);
        $alternate->method('getKey')->willReturn('example_pay');
        $alternate->method('getLabel')->willReturn('Example Pay');
        $alternate->method('getMode')->willReturn('sandbox');
        $alternate->method('isCheckoutAvailable')->willReturn(true);
        $alternate->method('supportsQuote')
            ->willReturnCallback(fn (int $amount, string $currency): bool => $currency === 'pln' && $amount >= 200);
        $alternate->method('isConfigured')->with('sandbox')->willReturn(true);
        $alternate->method('usesWallet')->with('sandbox')->willReturn(true);
        $alternate->expects($this->once())->method('checkout')->willReturn([
            'id' => $stripePayment->provider_session_id,
            'url' => 'https://checkout.example.test/order',
        ]);
        $alternate->expects($this->once())->method('inspect')
            ->willReturnCallback(fn (ShopPointPayment $payment): PointPaymentSnapshot => $this->snapshot($payment));
        $this->app->instance('test.example-pay', $alternate);
        $this->app->tag(['test.example-pay'], PointPaymentGateway::class);

        config(['item-shop.payments.example_pay.countries' => ['BR']]);
        $this->buyer->update(['country_code' => 'DE']);
        $this->actingAs($this->buyer)->get('/shop/points')->assertOk()
            ->assertSeeText('Continue to Stripe')
            ->assertDontSeeText('Continue to Example Pay');

        $this->buyer->update(['country_code' => 'BR']);
        $euroPack = $this->pack->replicate()->fill(['name' => 'EUR only pack', 'currency' => 'eur', 'sort_order' => 10]);
        $euroPack->save();
        $page = $this->actingAs($this->buyer)->get('/shop/points')->assertOk()
            ->assertSeeTextInOrder(['Continue to Stripe', 'Continue to Example Pay', 'EUR only pack']);
        $this->assertSame(1, substr_count((string) $page->getContent(), 'Continue to Example Pay'));
        $request = [
            'checkout_key' => (string) Str::uuid(), 'gateway' => 'example_pay', 'mode' => 'sandbox',
            'amount' => 1950, 'points' => 100, 'currency' => 'pln',
        ];
        $url = '/shop/points/'.$this->pack->id;
        $this->post('/shop/points/'.$euroPack->id, [...$request, 'currency' => 'eur'])->assertSessionHasErrors('payment');
        $this->post($url, $request)->assertRedirect('https://checkout.example.test/order');
        $this->post($url, [...$request, 'gateway' => 'stripe'])->assertSessionHasErrors('payment');

        $payment = ShopPointPayment::query()->where('gateway', 'example_pay')->sole();
        $this->assertSame($stripePayment->provider_session_id, $payment->provider_session_id);
        (new ProcessPointPaymentJob($payment->id))->handle(app(ReconcilePointPayment::class));
        $this->get('/account/point-purchases?payment='.$payment->id)->assertOk();
        $this->assertSame(PointPaymentState::Credited, $payment->refresh()->state);
        $this->assertSame(PointPaymentState::Pending, $stripePayment->refresh()->state);
        $this->assertSame(100, app(ShopPoints::class)->getBalance($this->buyer->id)['available']);
    }

    public function test_sandbox_wallet_switch_applies_to_new_sessions_and_credits_exactly_once(): void
    {
        $gateway = $this->createMock(StripeCheckoutApi::class);
        $gateway->expects($this->exactly(2))->method('checkout')
            ->willReturnCallback(fn (ShopPointPayment $payment): array => [
                'id' => 'cs_test_'.$payment->id, 'url' => 'https://checkout.stripe.com/example',
            ]);
        $this->app->instance(StripeCheckoutApi::class, $gateway);
        config(['item-shop.payments.stripe.sandbox_wallet' => false]);
        $request = ['gateway' => 'stripe', 'amount' => 1950, 'currency' => 'pln', 'points' => 100, 'mode' => 'sandbox'];
        $url = '/shop/points/'.$this->pack->id;
        $firstKey = (string) Str::uuid();
        $secondKey = (string) Str::uuid();

        $this->actingAs($this->buyer)->post($url, $request + ['checkout_key' => $firstKey])->assertRedirect();
        config(['item-shop.payments.stripe.sandbox_wallet' => true]);
        $this->post($url, $request + ['checkout_key' => $secondKey])->assertRedirect();
        $first = ShopPointPayment::query()->where('checkout_key', $firstKey)->sole();
        $second = ShopPointPayment::query()->where('checkout_key', $secondKey)->sole();
        $this->assertFalse($first->uses_wallet);
        $this->assertTrue($second->uses_wallet);
        $settlement = app(SettlePointPayment::class);
        $settlement->apply($second, $this->snapshot($second));
        $settlement->apply($second, $this->snapshot($second));
        $this->assertSame(100, app(ShopPoints::class)->getBalance($this->buyer->id)['available']);
        $this->assertDatabaseCount('shop_point_entries', 1);
    }

    public function test_stripe_sdk_receives_the_snapshot_and_the_localized_return_url(): void
    {
        config(['themes.public.preview_enabled' => true]);
        $this->buyer->update(['country_code' => 'BR']);
        $this->pack->update([
            'translations' => ['pl' => ['name' => 'Pakiet startowy', 'description' => 'Oferta dla graczy']],
            'regional_prices' => [['countries' => ['BR'], 'currency' => 'brl', 'amount' => 2590]],
        ]);
        $path = '/harbor/pl/shop/points';
        $this->actingAs($this->buyer)->get($path)->assertOk()
            ->assertSeeTextInOrder(['Pakiet startowy', 'Oferta dla graczy', '25,90 BRL']);

        $transport = $this->createMock(ClientInterface::class);
        $transport->expects($this->once())->method('request')->willReturnCallback(function (
            string $method,
            string $url,
            array $headers,
            array $params,
        ): array {
            $payment = ShopPointPayment::query()->sole();
            $this->assertSame('post', $method);
            $this->assertSame('https://api.stripe.com/v1/checkout/sessions', $url);
            $this->assertContains('Idempotency-Key: laac-point-payment-'.$payment->id, $headers);
            $this->assertSame(['card'], $params['allowed_payment_method_types']);
            $this->assertArrayNotHasKey('payment_method_types', $params);
            $price = $params['line_items'][0]['price_data'];
            $this->assertSame(['enabled' => 'false'], $params['adaptive_pricing']);
            $this->assertSame(2590, $price['unit_amount']);
            $this->assertSame('brl', $price['currency']);
            $this->assertSame('brl', $payment->currency);
            $this->assertSame('Pakiet startowy', $price['product_data']['name']);
            $this->assertSame('Oferta dla graczy', $price['product_data']['description']);
            $this->assertSame($payment->id, $params['client_reference_id']);
            $this->assertStringContainsString('/harbor/pl/account/point-purchases?payment=', $params['success_url']);
            $this->assertSame($params['success_url'].'&checkout=cancelled', $params['cancel_url']);

            return [json_encode([
                'id' => 'cs_test_sdk',
                'object' => 'checkout.session',
                'status' => 'open',
                'url' => 'https://checkout.stripe.com/test',
            ], JSON_THROW_ON_ERROR), 200, []];
        });
        ApiRequestor::setHttpClient($transport);
        $this->withoutExceptionHandling();
        try {
            $this->post($path.'/'.$this->pack->id, [
                'checkout_key' => (string) Str::uuid(),
                'gateway' => 'stripe',
                'amount' => 2590,
                'points' => 100,
                'mode' => 'sandbox',
                'currency' => 'brl',
            ])->assertRedirect('https://checkout.stripe.com/test');
        } finally {
            ApiRequestor::setHttpClient(CurlClient::instance());
        }
    }

    public function test_regional_pricing_falls_back_to_the_default_for_an_unmatched_country(): void
    {
        $this->buyer->update(['country_code' => 'GB']);
        $this->pack->update([
            'currency' => 'eur',
            'translations' => ['en' => ['name' => 'English pack', 'description' => 'Default translation']],
            'regional_prices' => [['countries' => ['BR'], 'currency' => 'brl', 'amount' => 2590]],
        ]);

        $this->actingAs($this->buyer)->get('/pl/shop/points')->assertOk()
            ->assertSeeTextInOrder(['English pack', 'Default translation', '19,50 EUR'])
            ->assertDontSeeText('25,90 BRL');
    }

    public function test_stripe_failures_use_the_dedicated_log_without_the_provider_payload(): void
    {
        Queue::fake();
        $gateway = $this->createMock(StripeCheckoutApi::class);
        $failure = ApiConnectionException::factory(
            'Example request contains sk_test_secret_fixture',
            503,
            '{"email":"buyer@example.test"}',
            jsonBody: ['error' => ['param' => 'payment_method_types']],
            httpHeaders: ['Request-Id' => 'req_Example'],
            stripeCode: 'api_error',
        );
        $gateway->expects($this->once())->method('checkout')->willThrowException($failure);
        $this->app->instance(StripeCheckoutApi::class, $gateway);

        $this->actingAs($this->buyer)->post('/shop/points/'.$this->pack->id, [
            'checkout_key' => (string) Str::uuid(),
            'gateway' => 'stripe',
            'amount' => 1950,
            'points' => 100,
            'mode' => 'sandbox',
            'currency' => 'pln',
        ])->assertSessionHasErrors('payment');

        $payment = ShopPointPayment::query()->sole();
        $payload = json_encode([
            'id' => 'evt_fake_decline',
            'object' => 'event',
            'type' => 'payment_intent.payment_failed',
            'livemode' => false,
            'data' => ['object' => [
                'id' => 'pi_fake_decline',
                'object' => 'payment_intent',
                'metadata' => ['laac_point_payment' => $payment->id],
                'last_payment_error' => ['code' => 'card_declined', 'message' => 'Card issuer data for buyer'],
            ]],
        ], JSON_THROW_ON_ERROR);
        $this->sendEvent($payload, 'whsec_invalid_fixture')->assertStatus(400);
        $this->sendEvent($payload, 'whsec_invalid_fixture')->assertStatus(400);
        $this->sendEvent($payload, 'whsec_sandbox_fake')->assertNoContent();
        $this->sendEvent($payload, 'whsec_sandbox_fake')->assertNoContent();

        $log = file_get_contents($this->stripeLogPath);
        $this->assertIsString($log);
        $this->assertStringContainsString('correlationId: ', $log);
        $this->assertStringContainsString($payment->id, $log);
        $this->assertStringContainsString('stripeRequestId: req_Example', $log);
        $this->assertStringContainsString('api_error', $log);
        $this->assertStringContainsString('payment_method_types', $log);
        $this->assertStringContainsString('stripeEventId: evt_fake_decline', $log);
        $this->assertStringContainsString('card_declined', $log);
        $this->assertSame(1, substr_count($log, ': stripe.provider_failed'));
        $this->assertSame(1, substr_count($log, ': stripe.webhook_rejected'));

        foreach (['sk_test_secret_fixture', 'whsec_sandbox_fake', 'buyer@example.test', 'Card issuer data'] as $value) {
            $this->assertStringNotContainsString($value, $log);
        }
    }

    public function test_verified_webhooks_are_durable_and_settle_using_the_original_mode_after_switching(): void
    {
        Queue::fake();
        $payment = $this->makePayment('sandbox', false);
        $gateway = $this->createMock(StripeCheckoutApi::class);
        $gateway->expects($this->once())->method('inspect')
            ->with(self::callback(fn (ShopPointPayment $record): bool => $record->mode === 'sandbox'))
            ->willReturn($this->snapshot($payment));
        $this->app->instance(StripeCheckoutApi::class, $gateway);
        config(['item-shop.payments.stripe.enabled' => false, 'item-shop.payments.stripe.mode' => 'live']);

        $payload = json_encode([
            'id' => 'evt_fake_completion',
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'livemode' => false,
            'data' => ['object' => ['id' => $payment->provider_session_id, 'object' => 'checkout.session']],
        ], JSON_THROW_ON_ERROR);
        $this->sendEvent($payload, 'whsec_invalid')->assertStatus(400);
        $this->sendEvent($payload, 'whsec_live_fake', 'live')->assertStatus(400);
        $this->sendEvent($payload, 'whsec_sandbox_fake')->assertNoContent();

        $receipt = ShopPointPaymentEvent::query()->where('provider_event_id', 'evt_fake_completion')->sole();
        Queue::assertPushed(ProcessStripeWebhookJob::class, fn ($job): bool => $job->reference === $receipt->id);
        app(ProcessStripePaymentEvent::class)->run($receipt->id);
        $this->sendEvent($payload, 'whsec_sandbox_fake')->assertNoContent();
        app(ProcessStripePaymentEvent::class)->run($receipt->id);
        $this->assertSame(PointPaymentState::Credited, $payment->refresh()->state);
        $this->assertSame(0, app(ShopPoints::class)->getBalance($this->buyer->id)['available']);
        $this->assertSame(1, app(ReadPointPaymentStatistics::class)->getDailyCredits('sandbox', 7)['payments']);
        $this->assertDatabaseCount('shop_point_entries', 0);
    }

    public function test_wallet_credit_is_idempotent_and_a_refund_cannot_consume_reserved_points(): void
    {
        $payment = $this->makePayment('live', true);
        $settlement = app(SettlePointPayment::class);
        $wallet = app(ShopPoints::class);
        $settlement->apply($payment, new PointPaymentSnapshot(
            $payment->id, $payment->gateway, 'live', 1950, 'pln', GatewayPaymentStatus::Pending,
            'pi_test', 'ch_declined', new PointPaymentReversal(0),
        ));
        $this->assertNull($payment->refresh()->provider_charge_id);
        $settlement->apply($payment, $this->snapshot($payment, amount: 1949));
        $this->assertSame('gateway_mismatch', $payment->refresh()->result_code);
        $settlement->apply($payment, $this->snapshot($payment));
        $settlement->apply($payment, $this->snapshot($payment));
        $this->assertSame(100, $wallet->getBalance($this->buyer->id)['available']);
        $this->assertDatabaseCount('shop_point_entries', 1);

        $wallet->record($this->buyer->id, 'reserve', 0, 60);
        $refund = $this->snapshot($payment, refund: 1950);
        $settlement->apply($payment, $refund);
        $this->assertTrue($payment->refresh()->purchase_hold);
        $this->assertSame(['available' => 40, 'reserved' => 60], $wallet->getBalance($this->buyer->id));
        $wallet->record($this->buyer->id, 'release', 0, -60);
        $settlement->apply($payment, $refund);
        $settlement->apply($payment, $refund);
        $this->assertFalse($payment->refresh()->purchase_hold);
        $this->assertSame(PointPaymentState::Refunded, $payment->state);
        $this->assertSame(0, $wallet->getBalance($this->buyer->id)['available']);
        $this->assertDatabaseCount('shop_point_entries', 4);
    }

    public function test_partial_refund_and_dispute_review_leave_a_single_cumulative_reversal(): void
    {
        $payment = $this->makePayment('live', true);
        $settlement = app(SettlePointPayment::class);
        $settlement->apply($payment, $this->snapshot($payment, refund: 975));
        $this->assertSame('partial_refund', $payment->refresh()->result_code);
        $settlement->approvePartial($payment->id, 1, 'Reviewed refund', 975);
        $this->assertSame(50, $payment->refresh()->reversed_points);

        $settlement->apply($payment, $this->snapshot($payment, refund: 975, dispute: GatewayDisputeStatus::Open));
        $this->assertTrue($payment->refresh()->purchase_hold);
        $settlement->apply($payment, $this->snapshot($payment, refund: 975));
        $this->assertFalse($payment->refresh()->purchase_hold);

        $settlement->apply($payment, $this->snapshot($payment, refund: 1950));
        $this->assertSame(100, $payment->refresh()->reversed_points);
        $this->assertDatabaseCount('shop_point_entries', 3);
    }

    public function test_won_dispute_restores_only_paid_points_once_and_allows_later_reversal(): void
    {
        $payment = $this->makePayment('live', true);
        $settlement = app(SettlePointPayment::class);
        $wallet = app(ShopPoints::class);
        $lost = $this->snapshot($payment, dispute: GatewayDisputeStatus::Lost);
        $won = $this->snapshot($payment, refund: 975, dispute: GatewayDisputeStatus::Won);
        $settlement->apply($payment, $this->snapshot($payment));
        $settlement->apply($payment, $lost);
        $settlement->apply($payment, $won);
        $this->assertSame(RestoreWonPointPayment::REVIEW_CODE, $payment->refresh()->result_code);
        $this->assertTrue($payment->purchase_hold);

        $gateway = $this->createMock(StripeCheckoutApi::class);
        $gateway->expects($this->exactly(2))->method('inspect')->willReturnOnConsecutiveCalls($lost, $won);
        $this->app->instance(StripeCheckoutApi::class, $gateway);
        $reconcile = app(ReconcilePointPayment::class);
        $assertRejected = function (string $note) use ($reconcile, $payment): void {
            try {
                $reconcile->restoreWonDispute($payment->id, 1, $note);
                $this->fail('A stale or repeated restoration was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('payment', $exception->errors());
            }
        };
        $assertRejected('Stale decision');
        $this->assertTrue($reconcile->restoreWonDispute($payment->id, 1, 'Verified late win'));
        $assertRejected('Already restored');

        $this->assertFalse($payment->refresh()->purchase_hold);
        $this->assertSame(PointPaymentState::Credited, $payment->state);
        $this->assertSame(50, $wallet->getBalance($this->buyer->id)['available']);
        $this->assertDatabaseHas('shop_point_payment_events', [
            'shop_point_payment_id' => $payment->id,
            'type' => 'dispute_win_restored',
            'admin_user_id' => 1,
            'note' => 'Verified late win',
        ]);

        $settlement->apply($payment, $this->snapshot($payment, refund: 1950));
        $this->assertSame(0, $wallet->getBalance($this->buyer->id)['available']);
        $this->assertDatabaseCount('shop_point_entries', 4);
    }

    public function test_scheduler_queues_due_purchases_and_recovers_checkout_when_sales_are_disabled(): void
    {
        config(['item-shop.payments.stripe.enabled' => false]);
        $payment = $this->makePayment('sandbox', false);
        $payment->update(['provider_session_id' => null, 'next_check_at' => now()->subMinute()]);
        $otherGateway = $payment->replicate()->fill([
            'id' => (string) Str::ulid(),
            'checkout_key' => (string) Str::uuid(),
            'gateway' => 'example_pay',
        ]);
        $otherGateway->save();
        Queue::fake();
        $this->artisan('shop:reconcile-stripe-payments')->assertSuccessful();
        Queue::assertPushed(ProcessPointPaymentJob::class, fn ($job): bool => $job->reference === $payment->id);
        Queue::assertNotPushed(ProcessPointPaymentJob::class, fn ($job): bool => $job->reference === $otherGateway->id);

        $gateway = $this->createMock(StripeCheckoutApi::class);
        $gateway->expects($this->once())->method('checkout')->willReturn(['id' => 'cs_test_recovered', 'url' => null]);
        $gateway->expects($this->once())->method('inspect')->willReturn($this->snapshot($payment));
        $this->app->instance(StripeCheckoutApi::class, $gateway);
        $reconcile = app(ReconcilePointPayment::class);
        $this->assertFalse($reconcile->run($otherGateway->id));
        $this->assertTrue($reconcile->run($payment->id));
        $this->assertSame(PointPaymentState::Pending, $otherGateway->refresh()->state);
        $this->assertSame(PointPaymentState::Credited, $payment->refresh()->state);
    }

    private function makePayment(string $mode, bool $usesWallet): ShopPointPayment
    {
        return ShopPointPayment::query()->create([
            'id' => (string) Str::ulid(),
            'checkout_key' => (string) Str::uuid(),
            'user_id' => $this->buyer->id,
            'buyer_id' => $this->buyer->id,
            'pack_name' => $this->pack->name,
            'points' => 100,
            'amount' => 1950,
            'currency' => 'pln',
            'mode' => $mode,
            'uses_wallet' => $usesWallet,
            'state' => PointPaymentState::Pending,
            'provider_session_id' => 'cs_'.$mode.'_test',
            'return_url' => 'https://laac.test/account/point-purchases',
            'checkout_expires_at' => now()->addHour(),
        ]);
    }

    private function snapshot(
        ShopPointPayment $payment,
        int $amount = 1950,
        int $refund = 0,
        ?GatewayDisputeStatus $dispute = null,
    ): PointPaymentSnapshot {
        return new PointPaymentSnapshot(
            $payment->id,
            $payment->gateway,
            $payment->mode,
            $amount,
            'pln',
            GatewayPaymentStatus::Paid,
            'pi_test',
            'ch_test',
            new PointPaymentReversal($refund, $dispute),
        );
    }

    private function sendEvent(string $payload, string $secret, string $mode = 'sandbox'): TestResponse
    {
        $timestamp = time();
        $signed = hash_hmac('sha256', "$timestamp.$payload", $secret);

        return $this->call('POST', '/api/stripe/point-payments/'.$mode, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signed",
        ], $payload);
    }
}
