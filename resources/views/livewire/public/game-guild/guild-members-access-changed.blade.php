<section class="space-y-3 text-stone-300">
    <p>{{ __('Your guild access changed. Returning to My Account.') }}</p>
    <x-forms.primary-link :href="public_route('account.dashboard')">{{ __('My Account') }}</x-forms.primary-link>
</section>
