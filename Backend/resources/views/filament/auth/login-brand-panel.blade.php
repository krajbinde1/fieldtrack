<aside class="ft-login-brand" aria-label="{{ config('brand.product_name') }}">
    <div class="ft-login-brand__inner">
        <div class="ft-login-brand__logo">
            <img class="ft-login-brand__icon" src="{{ asset('brand/skillnexus-icon.png') }}" alt="{{ config('brand.product_name') }}">
            <div class="ft-login-brand__identity">
                <strong class="ft-login-brand__name">{{ config('brand.product_name') }}</strong>
                <span class="ft-login-brand__tagline">{{ rtrim((string) config('brand.tagline'), '.') }}</span>
            </div>
        </div>

        <div class="ft-login-brand__copy">
            <h1 class="ft-login-brand__title">{{ config('brand.description') }}</h1>
        </div>

        <p class="ft-login-brand__footer">Authorized staff access</p>
    </div>
</aside>
