@extends('layouts.app')

@php
    $canonicalUrl = rtrim(config('app.url'), '/') . route('properties.show', $property->slug, absolute: false);
    $location = implode(', ', array_unique(array_filter([$property->city, $property->state])));
    $seoTitle = $property->meta_title ?: ($property->title . ($location ? " in {$location}" : '') . ' | BookTala');
    $listingDescription = Str::squish(strip_tags($property->short_description ?: $property->description ?? ''));
    $seoDescription = $property->meta_description ?: Str::limit(
        $listingDescription ?: ("View {$property->title}" . ($location ? " in {$location}" : '') . ' on BookTala.'),
        157,
    );
    $shareablePhotos = $property->images->sortByDesc('is_primary')
        ->filter(fn ($photo) => Str::startsWith($photo->image_path ?? '', ['https://', 'http://', '//']));
    $propertyPhotos = $shareablePhotos->pluck('image_path')
        ->map(fn ($url) => Str::startsWith($url, '//') ? parse_url($canonicalUrl, PHP_URL_SCHEME) . ':' . $url : $url)
        ->unique()->values();
    $previewPhoto = $shareablePhotos->first();
    $hasShareJpeg = $property->status === 'active' && $previewPhoto?->publicStoragePath() !== null;
    $previewImageUrl = $hasShareJpeg
        ? rtrim(config('app.url'), '/') . route('properties.share-image', [$property->slug, $previewPhoto->id], absolute: false)
        : ($propertyPhotos->first() ?? asset('images/booktala-logo.png'));
@endphp

@section('title', $seoTitle)
@section('meta_description', $seoDescription)
@section('meta_keywords', (string) $property->meta_keywords)
@section('canonical_url', $canonicalUrl)
@section('floating_whatsapp_display', 'hidden lg:flex')

@section('og_title', $seoTitle)
@section('og_description', $seoDescription)
@section('og_image', $previewImageUrl)
@section('og_image_details')
    @if (Str::startsWith($previewImageUrl, 'https://'))
        <meta property="og:image:secure_url" content="{{ $previewImageUrl }}">
    @endif
    @if ($hasShareJpeg)
        <meta property="og:image:type" content="image/jpeg">
        <meta property="og:image:width" content="{{ \App\Http\Controllers\Public\PropertyShareImageController::WIDTH }}">
        <meta property="og:image:height" content="{{ \App\Http\Controllers\Public\PropertyShareImageController::HEIGHT }}">
    @endif
@endsection

@section('twitter_title', $seoTitle)
@section('twitter_description', $seoDescription)
@section('twitter_image', $previewImageUrl)

@if ($property->status !== 'active')
    @section('extra_meta')
        <meta name="robots" content="noindex, follow">
    @endsection
@endif

@section('geo_meta')
    @if ($location)
        <meta name="geo.placename" content="{{ $location }}">
    @endif
    @if ($property->latitude !== null && $property->longitude !== null)
        <meta name="geo.position" content="{{ $property->latitude }};{{ $property->longitude }}">
        <meta name="ICBM" content="{{ $property->latitude }}, {{ $property->longitude }}">
    @endif
@endsection

@push('schema')
    @include('public.properties._schema')
@endpush

@push('styles')
<style>
    .thumbnail.active { outline: 2px solid var(--color-primary); outline-offset: -2px; }
    .calendar-day { width: 100%; min-height: 44px; }
    .calendar-day.disabled { background-color: #fee2e2; color: #9ca3af; cursor: not-allowed; }
    .calendar-day.available:hover { background-color: #dbeafe; cursor: pointer; }
    .calendar-day.check-in-date { background-color: var(--color-primary); color: white; }
    .calendar-day.check-out-date { background-color: var(--color-accent); color: white; }
    .calendar-day.in-range { background-color: #dbeafe; color: var(--color-primary); }
    #gallery-lightbox::backdrop { background: rgb(0 0 0 / 0.95); }
    html:has(#gallery-lightbox[open]) { overflow: hidden; }
    @media (max-width: 1023px) {
        html:has(.property-booking-bar) { scroll-padding-bottom: calc(5rem + env(safe-area-inset-bottom)); }
        body:has(.property-booking-bar) { padding-bottom: calc(5rem + env(safe-area-inset-bottom)); }
        .property-booking-bar { padding-bottom: calc(0.75rem + env(safe-area-inset-bottom)); }
    }
</style>
@endpush

@section('content')
<section class="py-4 md:py-8">
    <div class="container mx-auto px-4 md:px-6">
        <nav aria-label="Breadcrumb" class="mb-3 flex min-w-0 items-center gap-2 text-sm text-gray-600 md:mb-4">
            <a href="{{ route('home') }}" class="hover:text-primary">Home</a>
            <span class="mx-1 md:mx-2">/</span>
            <a href="{{ route('properties.index') }}" class="hover:text-primary">Apartments</a>
            <span class="mx-1 md:mx-2">/</span>
            <span class="min-w-0 truncate text-primary" aria-current="page">{{ $property->title }}</span>
        </nav>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:gap-x-8">
            <div class="min-w-0 lg:col-span-2 lg:col-start-1 lg:row-start-1">
                <div class="mb-4">
                    <h1 class="mb-1 break-words text-2xl font-bold leading-tight sm:text-3xl">{{ $property->title }}</h1>
                    <p class="mb-1 break-words text-sm font-medium text-gray-700">Unit {{ $property->unit_code }}</p>
                    <p class="break-words text-sm text-gray-600"><i class="fas fa-map-marker-alt mr-1 md:mr-2" aria-hidden="true"></i>{{ implode(', ', array_unique(array_filter([$property->address, $property->city, $property->state]))) }}</p>
                </div>

                @if ($property->images->isNotEmpty())
                    <button type="button" class="relative block w-full overflow-hidden rounded-2xl bg-gray-100" onclick="openGalleryModal()">
                        <img src="{{ $property->images->first()->image_path }}" id="mainImage" alt=""
                            fetchpriority="high" class="aspect-[4/3] w-full object-cover sm:aspect-video">
                        <span class="absolute bottom-3 right-3 inline-flex items-center gap-2 rounded-lg bg-black/75 px-3 py-2 text-sm font-semibold text-white">
                            <i class="fas fa-images" aria-hidden="true"></i> View {{ $property->images->count() }} {{ \Illuminate\Support\Str::plural('photo', $property->images->count()) }}
                        </span>
                    </button>
                    @if ($property->images->count() > 1)
                        <div aria-label="Property photo previews" class="mt-2 flex max-w-full gap-2 overflow-x-auto pb-1">
                            @foreach ($property->images as $idx => $image)
                                <button type="button" class="thumbnail h-12 w-16 shrink-0 overflow-hidden rounded-lg sm:h-16 sm:w-24 {{ $loop->first ? 'active' : '' }}"
                                    aria-label="Preview photo {{ $loop->iteration }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" onclick="setMainImage({{ $idx }})">
                                    <img src="{{ $image->image_path }}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
                                </button>
                            @endforeach
                        </div>
                    @endif
                @else
                    <div class="flex aspect-[16/9] items-center justify-center rounded-2xl bg-gray-100 text-sm text-gray-600">
                        No photos available
                    </div>
                @endif

                <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach ([['bed', $property->bedrooms, 'Bedrooms'], ['bath', $property->bathrooms, 'Bathrooms'], ['user', $property->max_guests, 'Guests'], ['toilet', $property->toilets, 'Toilets']] as [$icon, $count, $label])
                        <div class="flex min-w-0 items-center gap-2 rounded-lg bg-gray-100 px-2.5 py-2 text-sm text-gray-700">
                            <i class="fas fa-{{ $icon }} text-primary" aria-hidden="true"></i>
                            <span><strong>{{ $count }}</strong> {{ $label }}</span>
                        </div>
                    @endforeach
                </div>

                @if ($property->status === 'active')
                    @include('public.properties._share')
                @endif

            </div>

            @include('public.properties._booking')

            <div class="min-w-0 lg:col-span-2 lg:col-start-1 lg:row-start-2">
                <div class="mb-6 md:mb-8">
                    <h2 class="mb-3 text-xl font-bold md:text-2xl">About This Apartment</h2>
                    <div class="max-w-prose space-y-4 break-words leading-relaxed text-gray-700">
                        @foreach ($descriptionParagraphs as $paragraph)
                            <p class="whitespace-pre-line">{{ $paragraph }}</p>
                        @endforeach
                    </div>
                </div>

                <div class="mb-8">
                    <h2 class="text-2xl font-bold mb-4">Amenities</h2>
                    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                        @forelse($property->amenities as $amenity)
                        <div class="flex items-center gap-2">
                            <i class="fas {{ $amenity->icon }} text-accent"></i>
                            <span>{{ $amenity->name }}</span>
                        </div>
                        @empty
                        <p class="text-gray-500">No amenities listed</p>
                        @endforelse
                    </div>
                </div>

                <!-- House Rules & Stay Requirements -->
                <div class="mb-6 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6 md:mb-8">
                    <h2 class="text-xl md:text-2xl font-bold mb-4 text-gray-900 flex items-center gap-2.5">
                        <i class="fas fa-clipboard-list text-primary"></i> House Rules &amp; Stay Requirements
                    </h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 mb-4">
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/80 flex items-start gap-2.5">
                            <span class="text-red-500 text-lg mt-0.5"><i class="fas fa-ban-smoking"></i></span>
                            <div class="text-xs">
                                <span class="font-bold text-gray-900 block">No Indoor Smoking</span>
                                <span class="text-gray-500">Balcony smoking only</span>
                            </div>
                        </div>
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/80 flex items-start gap-2.5">
                            <span class="text-amber-500 text-lg mt-0.5"><i class="fas fa-glass-cheers"></i></span>
                            <div class="text-xs">
                                <span class="font-bold text-gray-900 block">No Parties or Events</span>
                                <span class="text-gray-500">Quiet hours: 10 PM – 7 AM</span>
                            </div>
                        </div>
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/80 flex items-start gap-2.5">
                            <span class="text-primary text-lg mt-0.5"><i class="fas fa-id-card"></i></span>
                            <div class="text-xs">
                                <span class="font-bold text-gray-900 block">Valid ID Required</span>
                                <span class="text-gray-500">Government ID at check-in</span>
                            </div>
                        </div>
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/80 flex items-start gap-2.5">
                            <span class="text-primary text-lg mt-0.5"><i class="fas fa-users"></i></span>
                            <div class="text-xs">
                                <span class="font-bold text-gray-900 block">Max {{ $property->max_guests }} Guests</span>
                                <span class="text-gray-500">Occupancy strictly enforced</span>
                            </div>
                        </div>
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/80 flex items-start gap-2.5">
                            <span class="text-emerald-500 text-lg mt-0.5"><i class="fas fa-clock"></i></span>
                            <div class="text-xs">
                                <span class="font-bold text-gray-900 block">Check-in: {{ $property->check_in_time ?? '2:00 PM' }}</span>
                                <span class="text-gray-500">Check-out: {{ $property->check_out_time ?? '11:00 AM' }}</span>
                            </div>
                        </div>
                        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200/80 flex items-start gap-2.5">
                            <span class="text-gray-500 text-lg mt-0.5"><i class="fas fa-paw"></i></span>
                            <div class="text-xs">
                                <span class="font-bold text-gray-900 block">No Pets</span>
                                <span class="text-gray-500">Notice required for service dogs</span>
                            </div>
                        </div>
                    </div>
                    @if($property->house_rules)
                    <div class="pt-3 border-t border-gray-100 text-sm text-gray-600 whitespace-pre-line leading-relaxed">
                        {{ $property->house_rules }}
                    </div>
                    @endif
                </div>

                <!-- Cancellation & Refund Policy -->
                <div class="mb-6 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6 md:mb-8">
                    <h2 class="text-xl md:text-2xl font-bold mb-4 text-gray-900 flex items-center gap-2.5">
                        <i class="fas fa-shield-alt text-primary"></i> Cancellation &amp; Refund Policy
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4 text-xs">
                        <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200">
                            <span class="font-bold text-emerald-950 block text-sm mb-1">Full Refund</span>
                            <p class="text-emerald-800">Cancel at least 7 days before check-in for a 100% refund of nightly rate and caution fee.</p>
                        </div>
                        <div class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200">
                            <span class="font-bold text-amber-950 block text-sm mb-1">50% Refund</span>
                            <p class="text-amber-800">Cancel between 48 hours and 7 days before check-in for 50% accommodation refund + 100% caution fee.</p>
                        </div>
                        <div class="p-3.5 rounded-xl bg-red-50/70 border border-red-200">
                            <span class="font-bold text-red-950 block text-sm mb-1">Non-Refundable</span>
                            <p class="text-red-800">Cancellations under 48 hours are non-refundable. Caution fee is refunded in full.</p>
                        </div>
                    </div>
                    <p class="text-xs text-gray-500">Processing fee (₦{{ number_format(config('booking.processing_fee', 2000)) }}) covers payment handling and is non-refundable. Read our full <a href="{{ route('pages.cancellation') }}" target="_blank" class="text-primary font-semibold underline">Cancellation Terms</a>.</p>
                    @if($property->cancellation_policy)
                    <div class="mt-3 pt-3 border-t border-gray-100 text-sm text-gray-600 whitespace-pre-line leading-relaxed">
                        {{ $property->cancellation_policy }}
                    </div>
                    @endif
                </div>

                <div class="mb-8">
                    <h2 class="text-2xl font-bold mb-4">Location</h2>
                    @php
                        $hasCoordinates = !empty($property->latitude) && !empty($property->longitude);
                        $mapQuery = trim(implode(', ', array_filter([
                            $property->address,
                            $property->city,
                            $property->state,
                            $property->country,
                        ])));

                        $embedTarget = $hasCoordinates
                            ? $property->latitude . ',' . $property->longitude
                            : $mapQuery;

                        $mapsEmbedUrl = 'https://maps.google.com/maps?output=embed&q=' . urlencode($embedTarget) . '&z=15';
                        $mapsOpenUrl = 'https://www.google.com/maps/search/?api=1&query=' . urlencode($embedTarget);
                    @endphp

                    <div class="rounded-lg overflow-hidden border border-gray-200 bg-gray-100">
                        <iframe
                            src="{{ $mapsEmbedUrl }}"
                            title="Map for {{ $property->title }}"
                            class="w-full h-64 md:h-80"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            allowfullscreen>
                        </iframe>
                    </div>
                    <div class="mt-3">
                        <a href="{{ $mapsOpenUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 text-sm font-medium text-primary hover:text-accent">
                            <i class="fas fa-map-marker-alt"></i>
                            Open in Google Maps
                        </a>
                    </div>
                </div>

                @if($property->reviews->count() > 0)
                <div class="mb-8">
                    <h2 class="text-2xl font-bold mb-4">Reviews</h2>
                    <div class="space-y-4">
                        @forelse($property->reviews as $review)
                        <div class="bg-gray-50 p-4 rounded-lg">
                            <div class="flex items-center mb-2">
                                <div class="w-10 h-10 bg-primary text-white rounded-full flex items-center justify-center font-bold">
                                    {{ substr($review->user->name, 0, 1) }}
                                </div>
                                <div class="ml-3">
                                    <h4 class="font-bold">{{ $review->user->name }}</h4>
                                    <div class="text-accent text-sm">
                                        @for($i = 1; $i <= 5; $i++)
                                        <i class="fas fa-star{{ $i <= $review->rating ? '' : '-o' }}"></i>
                                        @endfor
                                    </div>
                                </div>
                            </div>
                            <p class="text-gray-700">{{ $review->comment }}</p>
                        </div>
                        @empty
                        @endforelse
                    </div>
                </div>
                @endif
            </div>

        </div>

        @if($similarProperties->count() > 0)
        <div class="mt-12">
            <h2 class="text-2xl font-bold mb-6">Similar Properties</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                @foreach($similarProperties as $similar)
                <div class="bg-white rounded-lg shadow-lg overflow-hidden">
                    <div class="h-48 bg-gray-300">
                        @if($similar->primaryImage)
                            <img src="{{ $similar->primaryImage->image_path }}" alt="{{ $similar->title }}" loading="lazy" decoding="async" class="w-full h-full object-cover">
                        @endif
                    </div>
                    <div class="p-4">
                        <h3 class="font-bold mb-2">{{ $similar->title }}</h3>
                        <p class="text-gray-600 text-sm mb-2">{{ $similar->city }}</p>
                        <span class="text-primary font-bold">₦{{ number_format($similar->price_per_night) }}/night</span>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    <!-- Mobile Sticky Bottom Booking Bar -->
    <div class="property-booking-bar fixed inset-x-0 bottom-0 z-40 flex items-center justify-between gap-2 border-t border-gray-200 bg-white px-3 pt-3 shadow-lg sm:px-4 lg:hidden print:hidden">
        <div>
            <span class="text-[11px] text-gray-500 block leading-tight">Price per night</span>
            <span class="text-base font-black text-primary">₦{{ number_format($property->price_per_night) }}</span>
        </div>
        <div class="flex items-center gap-2">
            <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', \App\Models\Setting::get('phone', config('brand.phone'))) }}?text={{ urlencode('Hi BookTala Concierge, enquiry for ' . $property->title) }}" target="_blank" rel="noopener noreferrer" data-activity-click="contact" class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-emerald-500 bg-emerald-50 text-lg text-emerald-700" aria-label="Chat on WhatsApp">
                <i class="fab fa-whatsapp" aria-hidden="true"></i>
            </a>
            <a href="#property-booking" class="inline-flex min-h-11 items-center rounded-xl bg-primary px-3 text-sm font-bold text-white sm:px-5">
                Check Dates
            </a>
        </div>
    </div>

    <!-- Photo Lightbox Modal -->
    <dialog id="gallery-lightbox" aria-label="Property photos" class="fixed inset-0 m-0 h-dvh max-h-none w-full max-w-none bg-gray-950 text-white">
        <div class="flex h-full min-w-0 flex-col p-3 sm:p-6">
        <div class="flex items-center justify-between gap-2">
            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <span class="min-w-0 truncate text-sm font-bold md:text-base">{{ $property->title }}</span>
                <span id="gallery-counter" aria-live="polite" class="shrink-0 rounded-full bg-white/20 px-2.5 py-1 text-xs"></span>
            </div>
            <button type="button" autofocus aria-label="Close photos" onclick="closeGalleryModal()" class="flex size-11 shrink-0 items-center justify-center rounded-full bg-white/10 hover:bg-white/20">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <div id="gallery-photo-stage" class="relative my-3 flex min-h-0 flex-1 touch-pan-y items-center justify-center">
            @if ($property->images->count() > 1)
            <button type="button" aria-label="Previous photo" onclick="prevGalleryImage()" class="absolute left-2 z-10 flex size-11 items-center justify-center rounded-full bg-black/70">
                <i class="fas fa-chevron-left"></i>
            </button>
            @endif
            
            <img id="lightbox-image" alt="{{ $property->title }}" class="max-h-full max-w-full rounded-xl object-contain">
            
            @if ($property->images->count() > 1)
            <button type="button" aria-label="Next photo" onclick="nextGalleryImage()" class="absolute right-2 z-10 flex size-11 items-center justify-center rounded-full bg-black/70">
                <i class="fas fa-chevron-right"></i>
            </button>
            @endif
        </div>

        @if ($property->images->count() > 1)
        <div class="mx-auto flex max-w-full gap-2 overflow-x-auto pb-2">
            @foreach($property->images as $idx => $img)
            <button type="button" aria-label="Show photo {{ $loop->iteration }}" aria-pressed="false" onclick="showGalleryImage({{ $idx }})"
                class="lightbox-thumb h-11 w-16 shrink-0 overflow-hidden rounded border-2 border-transparent opacity-60 hover:opacity-100">
                <img src="{{ $img->image_path }}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
            </button>
            @endforeach
        </div>
        @endif
        </div>
    </dialog>
</section>

@push('scripts')
<script>
const unavailableDates = @json($unavailableDates);
let currentMonth = new Date().getMonth();
let currentYear = new Date().getFullYear();
let checkInDate = null;
let checkOutDate = null;
const calendarStatus = document.getElementById('calendar-status');
const dateFormatter = new Intl.DateTimeFormat('en-NG', { day: 'numeric', month: 'short', year: 'numeric' });

function displayDate(value) {
    const [year, month, day] = value.split('-').map(Number);
    return dateFormatter.format(new Date(year, month - 1, day));
}

function renderCalendar() {
    const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    document.getElementById('calendar-month').textContent = monthNames[currentMonth] + ' ' + currentYear;
    
    const firstDay = new Date(currentYear, currentMonth, 1).getDay();
    const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    
    let html = '';
    for (let i = 0; i < firstDay; i++) {
        html += '<div></div>';
    }
    
    for (let day = 1; day <= daysInMonth; day++) {
        const date = new Date(currentYear, currentMonth, day);
        const dateStr = [currentYear, String(currentMonth + 1).padStart(2, '0'), String(day).padStart(2, '0')].join('-');
        const isPast = date < today;
        const isUnavailable = unavailableDates.includes(dateStr);
        const isDisabled = isPast || isUnavailable;
        
        let classes = 'calendar-day flex items-center justify-center text-sm rounded ';
        
        if (checkInDate && checkOutDate && dateStr > checkInDate && dateStr < checkOutDate) {
            classes += ' in-range';
        } else if (isDisabled) {
            classes += 'disabled';
        } else {
            classes += 'available';
        }
        
        if (checkInDate === dateStr) {
            classes += ' check-in-date';
        }
        if (checkOutDate === dateStr) {
            classes += ' check-out-date';
        }
        
        const selected = dateStr === checkInDate || dateStr === checkOutDate;
        html += `<button type="button" class="${classes}" data-date="${dateStr}" aria-label="${displayDate(dateStr)}${isDisabled ? ', unavailable' : ''}" aria-pressed="${selected}" ${isDisabled ? 'disabled' : ''}>${day}</button>`;
    }
    
    document.getElementById('calendar-days').innerHTML = html;
}

function selectDate(dateStr) {
    if (!checkInDate || (checkInDate && checkOutDate)) {
        checkInDate = dateStr;
        checkOutDate = null;
        document.getElementById('check_in').value = dateStr;
        document.getElementById('check_out').value = '';
    } else if (dateStr > checkInDate) {
        if (unavailableDates.some(d => d > checkInDate && d < dateStr)) {
            calendarStatus.textContent = 'Some nights are unavailable. Choose an earlier check-out date or a different check-in date.';
            return;
        }
        checkOutDate = dateStr;
        document.getElementById('check_out').value = dateStr;
        window.dispatchEvent(new Event('booktala:dates-selected'));
    } else {
        checkInDate = dateStr;
        checkOutDate = null;
        document.getElementById('check_in').value = dateStr;
        document.getElementById('check_out').value = '';
    }
    
    calendarStatus.textContent = checkOutDate
        ? `Check-in ${displayDate(checkInDate)}. Check-out ${displayDate(checkOutDate)}.`
        : `Check-in ${displayDate(checkInDate)}. Choose your check-out date.`;
    updatePriceSummary();
    renderCalendar();
    document.querySelector(`#calendar-days [data-date="${dateStr}"]`).focus({ preventScroll: true });
}

document.getElementById('calendar-days').addEventListener('click', event => {
    const day = event.target.closest('button[data-date]');
    if (day && !day.disabled) selectDate(day.dataset.date);
});

function updatePriceSummary() {
    const pricePerNight = {{ $property->price_per_night }};
    const processingFee = {{ (float) config('booking.processing_fee') }};
    const cautionFee = {{ (float) config('booking.caution_fee') }};
    const summaryEl = document.getElementById('price-summary');
    const nightsEl = document.getElementById('nights-count');
    const taxEl = document.getElementById('tax-amount');
    const totalEl = document.getElementById('total-price');
    
    if (checkInDate && checkOutDate) {
        const start = new Date(checkInDate);
        const end = new Date(checkOutDate);
        const nights = Math.round((end - start) / (1000 * 60 * 60 * 24));
        
        if (nights > 0) {
            const subtotal = nights * pricePerNight;
            const vatRate = {{ (float) \App\Models\Setting::get('vat_rate', 7.5) }};
            const fallbackTax = subtotal * (vatRate / 100);
            const fallbackTotal = subtotal + fallbackTax + processingFee + cautionFee;
            nightsEl.textContent = nights;
            taxEl.textContent = '₦' + fallbackTax.toLocaleString(undefined, { maximumFractionDigits: 2 });
            totalEl.textContent = '₦' + fallbackTotal.toLocaleString(undefined, { maximumFractionDigits: 2 });
            summaryEl.classList.remove('hidden');

            const params = new URLSearchParams({
                check_in: checkInDate,
                check_out: checkOutDate,
                property_id: '{{ $property->id }}'
            });
            fetch('{{ route("availability.check") }}?' + params.toString())
                .then(response => response.json())
                .then(data => {
                    if (params.get('check_in') !== checkInDate || params.get('check_out') !== checkOutDate) return;
                    if (data.available && data.total_price !== null) {
                        taxEl.textContent = '₦' + Number(data.tax_amount || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
                        totalEl.textContent = '₦' + Number(data.total_price).toLocaleString(undefined, { maximumFractionDigits: 2 });
                        document.querySelector('[id="nights-count"]').textContent = data.nights;
                    }
                })
                .catch(() => {});
        } else {
            summaryEl.classList.add('hidden');
        }
    } else {
        summaryEl.classList.add('hidden');
    }
}

document.getElementById('prev-month').addEventListener('click', function() {
    currentMonth--;
    if (currentMonth < 0) { currentMonth = 11; currentYear--; }
    renderCalendar();
});

document.getElementById('next-month').addEventListener('click', function() {
    currentMonth++;
    if (currentMonth > 11) { currentMonth = 0; currentYear++; }
    renderCalendar();
});

document.getElementById('check-availability-btn').addEventListener('click', function() {
    const checkIn = document.getElementById('check_in').value;
    const checkOut = document.getElementById('check_out').value;
    const guests = document.getElementById('property-guests').value;
    
    if (!checkIn || !checkOut) {
        calendarStatus.textContent = 'Select both check-in and check-out dates to continue.';
        document.getElementById('availability-calendar').scrollIntoView({ block: 'center' });
        document.querySelector('#calendar-days button:not(:disabled)')?.focus({ preventScroll: true });
        return;
    }
    
    window.location.href = '{{ route("booking.show", $property->slug) }}?check_in=' + checkIn + '&check_out=' + checkOut + '&guests=' + guests;
});

renderCalendar();

// Gallery Lightbox
const propertyImages = @json($property->images->pluck('image_path')->values());
let currentGalleryIndex = 0;
let mainImageIndex = 0;
const galleryDialog = document.getElementById('gallery-lightbox');

function setMainImage(index) {
    mainImageIndex = index;
    document.getElementById('mainImage').src = propertyImages[index];
    document.querySelectorAll('.thumbnail').forEach((thumb, i) => {
        thumb.classList.toggle('active', i === index);
        thumb.setAttribute('aria-pressed', String(i === index));
    });
}

function openGalleryModal() {
    if (!propertyImages.length) return;
    galleryDialog.showModal();
    showGalleryImage(mainImageIndex);
}

function closeGalleryModal() {
    galleryDialog.close();
}

function showGalleryImage(index) {
    if (!propertyImages || propertyImages.length === 0) return;
    if (index < 0) index = propertyImages.length - 1;
    if (index >= propertyImages.length) index = 0;
    currentGalleryIndex = index;

    document.getElementById('lightbox-image').src = propertyImages[currentGalleryIndex];
    document.getElementById('gallery-counter').textContent = `${currentGalleryIndex + 1} of ${propertyImages.length}`;

    document.querySelectorAll('.lightbox-thumb').forEach((thumb, i) => {
        thumb.setAttribute('aria-pressed', String(i === currentGalleryIndex));
        if (i === currentGalleryIndex) {
            thumb.classList.add('border-white', 'opacity-100');
            thumb.classList.remove('opacity-60', 'border-transparent');
            thumb.scrollIntoView({ inline: 'center', block: 'nearest' });
        } else {
            thumb.classList.remove('border-white', 'opacity-100');
            thumb.classList.add('opacity-60', 'border-transparent');
        }
    });
}

function prevGalleryImage() {
    showGalleryImage(currentGalleryIndex - 1);
}

function nextGalleryImage() {
    showGalleryImage(currentGalleryIndex + 1);
}

galleryDialog.addEventListener('keydown', function(e) {
    if (e.key === 'ArrowLeft') prevGalleryImage();
    if (e.key === 'ArrowRight') nextGalleryImage();
});

const photoStage = document.getElementById('gallery-photo-stage');
let photoTouchStart;
photoStage.addEventListener('touchstart', event => {
    photoTouchStart = event.touches.length === 1 ? event.touches[0] : null;
}, { passive: true });
photoStage.addEventListener('touchend', event => {
    if (!photoTouchStart) return;
    const end = event.changedTouches[0];
    const horizontal = end.clientX - photoTouchStart.clientX;
    const vertical = end.clientY - photoTouchStart.clientY;
    photoTouchStart = null;
    if (Math.abs(horizontal) < 45 || Math.abs(horizontal) <= Math.abs(vertical)) return;
    showGalleryImage(currentGalleryIndex + (horizontal < 0 ? 1 : -1));
}, { passive: true });
</script>
@endpush
@endsection
