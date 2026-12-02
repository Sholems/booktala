@php
    $accommodation = [
        '@type' => ['Apartment', 'Accommodation'],
        '@id' => $canonicalUrl . '#apartment',
        'name' => $property->title,
        'description' => $seoDescription,
        'url' => $canonicalUrl,
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => $property->address,
            'addressLocality' => $property->city,
            'addressRegion' => $property->state,
            'addressCountry' => $property->country === 'Nigeria' ? 'NG' : $property->country,
        ],
        'numberOfBedrooms' => $property->bedrooms,
        'numberOfBathroomsTotal' => $property->bathrooms,
        'occupancy' => ['@type' => 'QuantitativeValue', 'maxValue' => $property->max_guests],
    ];

    if ($propertyPhotos->isNotEmpty()) {
        $accommodation['image'] = $propertyPhotos->all();
    }

    if ($property->latitude !== null && $property->longitude !== null) {
        $accommodation['geo'] = [
            '@type' => 'GeoCoordinates',
            'latitude' => (float) $property->latitude,
            'longitude' => (float) $property->longitude,
        ];
    }

    if ($property->status === 'active' && $property->price_per_night > 0) {
        $accommodation['offers'] = [
            '@type' => 'Offer',
            'price' => (float) $property->price_per_night,
            'priceCurrency' => 'NGN',
            'url' => $canonicalUrl,
        ];
    }

    if ($property->amenities->isNotEmpty()) {
        $accommodation['amenityFeature'] = $property->amenities->map(fn ($amenity) => [
            '@type' => 'LocationFeatureSpecification',
            'name' => $amenity->name,
            'value' => true,
        ])->all();
    }

    if ($property->reviews->isNotEmpty()) {
        $accommodation['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => round($property->reviews->avg('overall_rating'), 1),
            'reviewCount' => $property->reviews->count(),
        ];
        $accommodation['review'] = $property->reviews->take(5)->map(fn ($review) => [
            '@type' => 'Review',
            'reviewRating' => ['@type' => 'Rating', 'ratingValue' => $review->overall_rating],
            'author' => ['@type' => 'Person', 'name' => $review->user?->name ?? 'Verified Guest'],
            'reviewBody' => $review->comment,
        ])->all();
    }

    $breadcrumbItems = [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Apartments', 'item' => route('properties.index')],
        ['@type' => 'ListItem', 'position' => 3, 'name' => $property->title, 'item' => $canonicalUrl],
    ];

    $schema = [
        '@context' => 'https://schema.org',
        '@graph' => [
            $accommodation,
            [
                '@type' => 'BreadcrumbList',
                '@id' => $canonicalUrl . '#breadcrumb',
                'itemListElement' => $breadcrumbItems,
            ],
        ],
    ];
@endphp

<script type="application/ld+json" id="property-structured-data">{!! json_encode($schema, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) !!}</script>
