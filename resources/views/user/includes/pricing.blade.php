@php
    $lang = app()->getLocale();
    $pricingService = app(\App\Services\PricingCurrencyService::class);
    $currencyId = auth()->check() ? $pricingService->getCurrencyIdForUser(auth()->user()) : null;
@endphp

<div class="pricing-list">
    <div class="row pricing-slider">

        @foreach ($Pricing as $item)
        @php
            $matchedPrice = $currencyId ? $pricingService->getPriceForCurrency($item->price, $currencyId) : ($item->price[0] ?? null);
            $displayPrice = is_array($matchedPrice) ? ($matchedPrice['final_price'] ?? ($matchedPrice['price'] ?? '')) : '';
        @endphp
        <div class="col-lg-4">
            <div class="pricing-box wow fadeup-animation" data-wow-delay="0.4s">
                <div class="pricing-text">
                    <h3 class="h3-title">{{ $item->{$lang.'_title'} }}</h3>
                    <p> {{ $item->users_count }} </p>
                    <ul>
                        @if(is_array($item->description))
                            @foreach($item->description as $desc)
                                <li>
                                    <span class="icon"><i class="fa fa-check" aria-hidden="true"></i></span>
                                    {{ is_array($desc) ? ($desc[$lang] ?? ($desc['ar'] ?? ($desc['en'] ?? ''))) : $desc }}
                                </li>
                            @endforeach
                        @endif
                    </ul>
                    <div class="pricing-rate">
                        <p><span style="font-size: 30px;"> {{ $displayPrice }} </span></p>
                    </div>
                    <a href="" class="sec-btn" title="{{ $lang == 'en' ? 'Join Now' : 'أنضم الان' }}">
                        <span>{{ $lang == 'en' ? 'Join Now' : 'أنضم الان' }}</span>
                    </a>
                </div>
            </div>
        </div>
        @endforeach

    </div>
</div>
