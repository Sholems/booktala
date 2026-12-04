@if ($rateListings->isNotEmpty())
    @php
        $pricingSection = $sectionsArray['pricing'];
        $columns = match ($rateListings->count()) {
            1 => 'grid-cols-1',
            2 => 'grid-cols-1 sm:grid-cols-2',
            3 => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3',
            default => 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4',
        };
        $processingFee = (float) config('booking.processing_fee');
        $cautionFee = (float) config('booking.caution_fee');
    @endphp

    <section class="border-y border-gray-100 bg-white py-16 md:py-24">
        <div class="container mx-auto px-4 md:px-6">
            <div class="mb-10 flex flex-wrap items-end justify-between gap-4 md:mb-12">
                <div class="max-w-xl">
                    <h2 class="text-3xl font-bold leading-tight text-primary md:text-4xl">{{ $pricingSection->title ?? 'Our Rates' }}</h2>
                    <p class="mt-3 text-base leading-relaxed text-gray-600 md:text-lg">{{ $pricingSection->subtitle ?? 'See the base nightly rates for our apartments.' }}</p>
                </div>
                @if ($activePropertyCount > $rateListings->count())
                    <a href="{{ route('properties.index') }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-bold text-primary hover:text-accent">
                        View all apartments <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </a>
                @endif
            </div>

            <div class="grid gap-5 {{ $columns }}">
                @foreach ($rateListings as $listing)
                    <article class="flex min-w-0 flex-col rounded-2xl border p-6 md:p-7 {{ $loop->first ? 'border-primary bg-primary text-white' : 'border-gray-200 bg-white' }}">
                        <div class="flex size-11 items-center justify-center rounded-xl {{ $loop->first ? 'bg-white/10 text-white' : 'bg-primary/5 text-primary' }}">
                            <i class="fas fa-bed" aria-hidden="true"></i>
                        </div>
                        <h3 class="mt-5 break-words text-lg font-semibold {{ $loop->first ? 'text-white' : 'text-primary' }}">{{ $listing->title }}</h3>
                        <p class="mt-1 break-words text-sm {{ $loop->first ? 'text-gray-200' : 'text-gray-600' }}">{{ $listing->city }} · {{ $listing->unit_code }}</p>
                        <p class="mt-1 text-sm {{ $loop->first ? 'text-gray-200' : 'text-gray-600' }}">
                            {{ $listing->bedrooms > 0 ? $listing->bedrooms . ' ' . Str::plural('bedroom', $listing->bedrooms) : 'Studio' }}
                        </p>
                        <div class="mt-auto pt-6">
                            <p class="flex flex-wrap items-baseline gap-x-1.5">
                                <span class="text-3xl font-bold tracking-tight {{ $loop->first ? 'text-white' : 'text-primary' }}">₦{{ number_format($listing->price_per_night, Str::endsWith($listing->price_per_night, '.00') ? 0 : 2) }}</span>
                                <span class="text-sm {{ $loop->first ? 'text-gray-200' : 'text-gray-600' }}">/ night</span>
                            </p>
                            <a href="{{ route('booking.show', $listing->slug) }}" aria-label="Book {{ $listing->title }}, {{ $listing->unit_code }}"
                                class="mt-5 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full px-5 py-3 text-sm font-semibold transition {{ $loop->first ? 'bg-accent text-white hover:bg-accent/90' : 'border border-primary text-primary hover:bg-primary hover:text-white' }}">
                                Book now <i class="fas fa-arrow-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="mt-6 space-y-1 text-sm leading-relaxed text-gray-600">
                <p>Nightly rates can vary by date. Your booking quote shows the full total.</p>
                @if ($processingFee > 0 || $cautionFee > 0)
                    <p>
                        @if ($processingFee > 0)
                            Processing fee: ₦{{ number_format($processingFee, fmod($processingFee, 1.0) ? 2 : 0) }} per booking.
                        @endif
                        @if ($cautionFee > 0)
                            Refundable caution deposit: ₦{{ number_format($cautionFee, fmod($cautionFee, 1.0) ? 2 : 0) }} per booking.
                        @endif
                    </p>
                @endif
            </div>
        </div>
    </section>
@endif
