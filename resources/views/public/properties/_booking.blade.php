<aside class="min-w-0 lg:col-start-3 lg:row-span-2 lg:row-start-1" aria-labelledby="booking-title">
    <div id="property-booking" class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6 lg:sticky lg:top-24" tabindex="-1">
        <h2 id="booking-title" class="mb-2 text-xl font-bold">Book your stay</h2>
        <div class="mb-4">
            <span class="text-3xl font-bold text-primary">₦{{ number_format($property->price_per_night) }}</span>
            <span class="text-gray-500">/night</span>
        </div>

        @if($property->price_per_week || $property->price_per_month)
        <div class="mb-4 text-sm">
            @if($property->price_per_week)
            <div class="flex justify-between py-2 border-b">
                <span class="text-gray-600">Weekly</span>
                <span class="font-bold">₦{{ number_format($property->price_per_week) }}</span>
            </div>
            @endif
            @if($property->price_per_month)
            <div class="flex justify-between py-2 border-b">
                <span class="text-gray-600">Monthly</span>
                <span class="font-bold">₦{{ number_format($property->price_per_month) }}</span>
            </div>
            @endif
        </div>
        @endif

        <div class="mb-4">
            <h3 id="calendar-title" class="mb-2 text-sm font-semibold text-gray-800">Select dates</h3>
            <div id="availability-calendar" class="rounded-xl border border-gray-200 bg-gray-50 p-2 sm:p-3" role="group" aria-labelledby="calendar-title" aria-describedby="calendar-status">
                <div class="mb-2 flex items-center justify-between">
                    <button type="button" id="prev-month" aria-label="Previous month" class="size-11 shrink-0 rounded-lg hover:bg-gray-200"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
                    <span id="calendar-month" class="text-center text-sm font-semibold" aria-live="polite"></span>
                    <button type="button" id="next-month" aria-label="Next month" class="size-11 shrink-0 rounded-lg hover:bg-gray-200"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
                </div>
                <div class="grid grid-cols-7 gap-1 text-center text-xs mb-2">
                    <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                </div>
                <div id="calendar-days" class="grid grid-cols-7 gap-1"></div>
            </div>
            <p id="calendar-status" role="status" class="mt-2 text-sm leading-snug text-gray-700">Choose your check-in date.</p>
            <input type="hidden" id="check_in" name="check_in">
            <input type="hidden" id="check_out" name="check_out">
        </div>

        <div class="mb-4">
            <label for="property-guests" class="mb-2 block text-sm font-semibold text-gray-800">Guests</label>
            <select id="property-guests" name="guests" class="min-h-11 w-full rounded-lg border border-gray-300 px-3 text-base" required>
                @for($i = 1; $i <= $property->max_guests; $i++)
                <option value="{{ $i }}">{{ $i }} Guest{{ $i > 1 ? 's' : '' }}</option>
                @endfor
            </select>
        </div>

        <div id="price-summary" class="hidden mb-4 p-3 bg-gray-50 rounded-lg">
            <div class="flex justify-between text-sm mb-1">
                <span>Price per night</span>
                <span>₦{{ number_format($property->price_per_night) }}</span>
            </div>
            <div class="flex justify-between text-sm mb-1">
                <span>Number of nights</span>
                <span id="nights-count">0</span>
            </div>
            <div class="flex justify-between text-sm mb-1">
                <span>VAT ({{ rtrim(rtrim(number_format((float) \App\Models\Setting::get('vat_rate', 7.5), 2, '.', ''), '0'), '.') }}%)</span>
                <span id="tax-amount">₦0</span>
            </div>
            <div class="flex justify-between text-sm mb-1">
                <span>Processing fee <span class="text-xs text-gray-400 font-normal">(non-refundable)</span></span>
                <span id="processing-fee" class="ml-2 shrink-0">₦{{ number_format((float) config('booking.processing_fee')) }}</span>
            </div>
            <div class="flex justify-between text-sm mb-1">
                <span>Caution deposit <span class="text-xs text-emerald-600 font-semibold">(100% refundable)</span></span>
                <span id="caution-fee" class="ml-2 shrink-0">₦{{ number_format((float) config('booking.caution_fee')) }}</span>
            </div>
            <div class="flex justify-between font-bold text-lg border-t pt-2 mt-2">
                <span>Total</span>
                <span id="total-price" class="text-primary font-black">₦0</span>
            </div>
        </div>

        <button type="button" id="check-availability-btn" class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary px-3 py-2 font-bold text-white hover:bg-primary/90">
            <span>Continue to booking</span>
            <i class="fas fa-arrow-right text-xs"></i>
        </button>

        <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', \App\Models\Setting::get('phone', config('brand.phone'))) }}?text={{ urlencode('Hi BookTala Concierge, I have an enquiry about ' . $property->title . ':') }}" target="_blank" rel="noopener noreferrer" data-activity-click="contact" class="mt-2.5 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-emerald-500 bg-emerald-50/50 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-100">
            <i class="fab fa-whatsapp text-emerald-600 text-base"></i>
            <span>Ask Host on WhatsApp</span>
        </a>

        <div class="mt-6 text-sm text-gray-600">
            <div class="flex justify-between py-2">
                <span>Check-in</span>
                <span class="font-medium">{{ $property->check_in_time }}</span>
            </div>
            <div class="flex justify-between py-2">
                <span>Check-out</span>
                <span class="font-medium">{{ $property->check_out_time }}</span>
            </div>
            <div class="flex justify-between py-2">
                <span>Min. nights</span>
                <span class="font-medium">{{ $property->min_nights }}</span>
            </div>
        </div>
    </div>
</aside>
