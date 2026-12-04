<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\HomepageSection;
use App\Models\Page;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\Review;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeoGeoAeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_xml_returns_valid_xml_with_properties_pages_and_blogs(): void
    {
        $property = Property::create([
            'title' => 'Luxury Lekki Oceanview Penthouse',
            'slug' => 'luxury-lekki-oceanview-penthouse',
            'description' => 'A prime waterfront serviced apartment in Lekki Phase 1.',
            'address' => '12 Admiralty Way, Lekki Phase 1',
            'city' => 'Lekki',
            'state' => 'Lagos',
            'price_per_night' => 125000,
            'max_guests' => 4,
            'min_nights' => 1,
            'max_nights' => 30,
            'bedrooms' => 2,
            'bathrooms' => 2,
            'toilets' => 2,
            'status' => 'active',
        ]);

        PropertyImage::create([
            'property_id' => $property->id,
            'image_path' => 'properties/oceanview-1.jpg',
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        $inactiveProperty = Property::create([
            'title' => 'Hidden Secret Villa',
            'slug' => 'hidden-secret-villa',
            'description' => 'Not active yet.',
            'address' => 'Unpublished road',
            'city' => 'Lagos',
            'state' => 'Lagos',
            'price_per_night' => 50000,
            'max_guests' => 2,
            'min_nights' => 1,
            'max_nights' => 10,
            'bedrooms' => 1,
            'bathrooms' => 1,
            'toilets' => 1,
            'status' => 'inactive',
        ]);

        $page = Page::create([
            'title' => 'Concierge and Chauffeur Services',
            'slug' => 'concierge-services',
            'content' => 'Full service details.',
            'is_published' => true,
        ]);

        $blog = Blog::create([
            'title' => 'The Ultimate Guide to Shortlet Stays in Victoria Island',
            'slug' => 'ultimate-guide-shortlets-vi',
            'content' => 'Comprehensive insider guide to staying in Victoria Island, Lagos.',
            'is_published' => true,
            'published_at' => now()->subDay(),
        ]);

        $draftBlog = Blog::create([
            'title' => 'Draft Blog Post',
            'slug' => 'draft-blog-post',
            'content' => 'Draft post.',
            'is_published' => false,
        ]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('text/xml', $response->headers->get('Content-Type'));

        $content = $response->getContent();
        $this->assertStringContainsString('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"', $content);
        $this->assertStringContainsString(route('properties.show', $property->slug), $content);
        $this->assertStringContainsString('<image:image>', $content);
        $this->assertStringContainsString(route('pages.show', $page->slug), $content);
        $this->assertStringContainsString(route('blog.show', $blog->slug), $content);

        // Inactive / draft items must be excluded
        $this->assertStringNotContainsString(route('properties.show', $inactiveProperty->slug), $content);
        $this->assertStringNotContainsString(route('blog.show', $draftBlog->slug), $content);
    }

    public function test_robots_txt_returns_proper_crawler_directives_and_sitemap(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();
        $this->assertStringContainsString('text/plain', $response->headers->get('Content-Type'));

        $content = $response->getContent();
        $this->assertStringContainsString('User-agent: *', $content);
        $this->assertStringContainsString('Disallow: /admin/', $content);
        $this->assertStringContainsString('Disallow: /customer/', $content);
        $this->assertStringContainsString('Disallow: /staff/', $content);
        $this->assertStringContainsString('User-agent: GPTBot', $content);
        $this->assertStringContainsString('User-agent: PerplexityBot', $content);
        $this->assertStringContainsString('User-agent: ClaudeBot', $content);
        $this->assertStringContainsString('Sitemap: '.url('/sitemap.xml'), $content);
    }

    public function test_llms_txt_endpoint_serves_markdown_grounding_document(): void
    {
        $response = $this->get('/llms.txt');

        $response->assertOk();
        $this->assertStringContainsString('text/markdown', $response->headers->get('Content-Type'));

        $content = $response->getContent();
        $this->assertStringContainsString('# BookTala', $content);
        $this->assertStringContainsString('G-Briel Property Ltd', $content);
        $this->assertStringContainsString('## Canonical URLs', $content);
        $this->assertStringContainsString('## Core Value Propositions & Guarantees', $content);
    }

    public function test_homepage_contains_global_schema_and_og_metadata(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('<meta property="og:site_name" content="BookTala"', $content);
        $this->assertStringContainsString('"@type": "Organization"', $content);
        $this->assertStringContainsString('"@type": "WebSite"', $content);
        $this->assertStringContainsString('"@type": "SearchAction"', $content);
        $this->assertStringContainsString('"@type": "LodgingBusiness"', $content);
        $this->assertStringContainsString('G-Briel Property Ltd', $content);
        $this->assertStringContainsString('<meta name="geo.region" content="NG-LA">', $content);
        $this->assertStringContainsString('<meta name="ICBM" content="6.4474, 3.4723">', $content);
    }

    public function test_homepage_rate_cards_follow_active_listings_and_their_booking_links(): void
    {
        HomepageSection::create([
            'section_key' => 'pricing',
            'title' => 'Our Rates',
            'is_visible' => true,
            'content' => json_encode(['regular' => [['type' => 'Old flat rate', 'price' => '₦12,345']]]),
        ]);
        config(['booking.processing_fee' => 2400, 'booking.caution_fee' => 25000]);
        $listing = Unit::factory()->create([
            'title' => 'Deborah Haven Studio',
            'unit_code' => 'DH-ST-01',
            'city' => 'Badagry',
            'bedrooms' => 0,
            'price_per_night' => 60000.50,
        ]);
        Unit::factory()->create(['title' => 'Private Listing', 'status' => 'inactive', 'price_per_night' => 78888]);

        $this->get(route('home'))->assertOk()
            ->assertSee('Our Rates')
            ->assertSee('Deborah Haven Studio')
            ->assertSee('Badagry · DH-ST-01')
            ->assertSee('₦60,000.50')
            ->assertSee('href="'.route('booking.show', $listing->slug).'"', false)
            ->assertSee('Processing fee: ₦2,400')
            ->assertSee('Refundable caution deposit: ₦25,000')
            ->assertDontSee('Private Listing')
            ->assertDontSee('Old flat rate');

        $listing->update(['price_per_night' => 72500]);
        $this->get(route('home'))->assertOk()->assertSee('₦72,500')->assertDontSee('₦60,000.50');

        $listing->update(['status' => 'inactive']);
        $this->get(route('home'))->assertOk()->assertDontSee('Our Rates')->assertDontSee('Deborah Haven Studio');
    }

    public function test_homepage_destinations_and_shortcuts_follow_active_listings(): void
    {
        HomepageSection::create(['section_key' => 'featured_properties', 'title' => 'Our Apartments', 'is_visible' => true]);
        Unit::factory()->create(['title' => 'Badagry Studio', 'city' => 'Badagry']);
        Unit::factory()->create(['title' => 'Badagry Two Bedroom', 'city' => ' badagry ']);
        Unit::factory()->create(['title' => 'Abuja Stay', 'city' => 'Abuja', 'state' => 'FCT']);
        Unit::factory()->create(['title' => 'Lekki Stay', 'city' => 'Lekki', 'address' => '10 Badagry Road']);
        Unit::factory()->create(['city' => 'Epe', 'status' => 'inactive']);
        $destination = route('properties.index', ['city' => 'Badagry', 'match_city' => 1]);

        $this->get(route('home'))->assertOk()
            ->assertSee('name="match_city" value="1"', false)
            ->assertSee('value="Abuja"', false)
            ->assertSee('value="Badagry"', false)
            ->assertDontSee('value="Epe"', false)
            ->assertDontSee('value="Ikoyi"', false)
            ->assertSee('All destinations (4)')
            ->assertSee('Badagry (2)')
            ->assertSee('href="'.e($destination).'"', false);

        $this->get($destination)->assertOk()
            ->assertSee('Badagry Studio')
            ->assertSee('Badagry Two Bedroom')
            ->assertDontSee('Lekki Stay')
            ->assertDontSee('Abuja Stay');

        $this->get(route('properties.index', ['city' => 'badagry']))->assertOk()
            ->assertSee('Lekki Stay');
    }

    public function test_apartment_page_contains_accommodation_schema_breadcrumbs_and_og_tags(): void
    {
        $property = Property::create([
            'title' => 'Signature 3-Bedroom Ikoyi Suite',
            'slug' => 'signature-3-bedroom-ikoyi-suite',
            'description' => 'Ultra-luxury high-rise apartment in Old Ikoyi with private pool and 24/7 power.',
            'address' => '5 Glover Road, Ikoyi',
            'city' => 'Ikoyi',
            'state' => 'Lagos',
            'price_per_night' => 250000,
            'max_guests' => 6,
            'min_nights' => 2,
            'max_nights' => 60,
            'bedrooms' => 3,
            'bathrooms' => 3,
            'toilets' => 4,
            'status' => 'active',
        ]);

        $response = $this->get(route('properties.show', $property->slug));

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('<meta property="og:title"', $content);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $content);
        $schema = $this->propertyStructuredData($content);
        $this->assertSame(['Apartment', 'Accommodation'], $schema['@graph'][0]['@type']);
        $this->assertSame('5 Glover Road, Ikoyi', $schema['@graph'][0]['address']['streetAddress']);
        $this->assertArrayNotHasKey('amenityFeature', $schema['@graph'][0]);
        $this->assertSame('BreadcrumbList', $schema['@graph'][1]['@type']);
        $response->assertSee('<meta property="og:image" content="'.asset('images/booktala-logo.png').'">', false);
        $response->assertSee('Social previews require the published property link.');
        $this->assertStringContainsString('Signature 3-Bedroom Ikoyi Suite', $content);

        config(['app.url' => 'https://booktala.test']);
        $canonical = 'https://booktala.test/apartments/'.$property->slug;
        $property->update([
            'meta_title' => 'Ikoyi "Signature" Suite',
            'meta_description' => 'Stay near Glover Road & explore Ikoyi.',
        ]);
        $property->images()->create(['image_path' => 'https://cdn.example.test/gallery.jpg', 'sort_order' => 0]);
        $property->images()->create([
            'image_path' => 'https://cdn.example.test/primary.jpg',
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        $this->get(route('properties.show', $property->slug).'?utm_source=example')->assertOk()
            ->assertSee('<title>Ikoyi &quot;Signature&quot; Suite</title>', false)
            ->assertSee('<meta name="description" content="Stay near Glover Road &amp; explore Ikoyi.">', false)
            ->assertSee('<link rel="canonical" href="'.$canonical.'">', false)
            ->assertSee('<meta property="og:url" content="'.$canonical.'">', false)
            ->assertSee('<meta property="og:image" content="https://cdn.example.test/primary.jpg">', false)
            ->assertSee('<meta name="twitter:image" content="https://cdn.example.test/primary.jpg">', false)
            ->assertSee('https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($canonical), false)
            ->assertSee('https://wa.me/?text='.rawurlencode($property->title.' '.$canonical), false)
            ->assertSee('data-copy-link data-url="'.$canonical.'"', false)
            ->assertDontSee('name="robots" content="noindex, follow"', false);

        $property->update(['status' => 'inactive']);

        $this->get(route('properties.show', $property->slug))->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertDontSee('data-property-share', false);
    }

    public function test_apartment_description_preserves_written_paragraphs_and_line_breaks(): void
    {
        $property = Unit::factory()->create([
            'description' => "A private apartment in Badagry.\r\n\r\nFeatures include:\r\n- A full kitchen\r\n- A <private> balcony",
        ]);

        $this->get(route('properties.show', $property->slug))->assertOk()
            ->assertSee('About This Apartment')
            ->assertDontSee('About This Property')
            ->assertSee('<p class="whitespace-pre-line">A private apartment in Badagry.</p>', false)
            ->assertSee("<p class=\"whitespace-pre-line\">Features include:\r\n- A full kitchen\r\n- A &lt;private&gt; balcony</p>", false);
    }

    public function test_long_apartment_descriptions_are_split_at_sentence_boundaries(): void
    {
        $intro = trim(str_repeat('The apartment has room to relax and a well-equipped kitchen for longer stays. ', 4));
        $ending = 'A private balcony overlooks the courtyard and gives guests a quiet place to sit.';
        $property = Unit::factory()->create(['description' => $intro.' '.$ending]);

        $this->get(route('properties.show', $property->slug))->assertOk()
            ->assertSee('<p class="whitespace-pre-line">'.$intro.'</p>', false)
            ->assertSee('<p class="whitespace-pre-line">'.$ending.'</p>', false);
    }

    public function test_uploaded_primary_photo_has_a_public_compact_social_preview(): void
    {
        Storage::fake('public');
        $property = Unit::factory()->create();
        $key = UploadedFile::fake()->image('cover.png', 1448, 1086)->store('property-images', 'public');
        $photo = $property->images()->create(['image_path' => $key, 'is_primary' => true]);
        $preview = route('properties.share-image', [$property->slug, $photo->id]);

        $this->get(route('properties.show', $property->slug))->assertOk()
            ->assertSee('<meta property="og:image" content="'.$preview.'">', false)
            ->assertSee('<meta property="og:image:type" content="image/jpeg">', false)
            ->assertSee('<meta property="og:image:width" content="1200">', false)
            ->assertSee('<meta property="og:image:height" content="630">', false);

        $response = $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $bytes = $response->getContent();
        $this->assertLessThan(600_000, strlen($bytes));
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($bytes), 0, 3));
        $this->head($preview)->assertOk()->assertHeader('Content-Length', (string) strlen($bytes));

        Storage::disk('public')->delete($key);
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $property->update(['status' => 'inactive']);
        $this->get($preview)->assertNotFound();
    }

    public function test_faq_page_contains_faqpage_schema_and_concise_aeo_answers(): void
    {
        $response = $this->get(route('pages.faq'));

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('"@type": "FAQPage"', $content);
        $this->assertStringContainsString('"@type": "Question"', $content);
        $this->assertStringContainsString('"@type": "Answer"', $content);
        $this->assertStringContainsString('How do I book an apartment with BookTala?', $content);
        $this->assertStringContainsString('Is 24/7 electricity guaranteed in BookTala apartments?', $content);
        $this->assertStringContainsString('What payment methods are supported?', $content);
    }

    public function test_blog_post_contains_blogposting_schema_and_article_meta(): void
    {
        $blog = Blog::create([
            'title' => 'Top 10 Benefits of Direct Booking vs OTAs in 2026',
            'slug' => 'top-10-direct-booking-benefits',
            'excerpt' => 'Why booking directly with BookTala provides zero hidden markups and personalized concierge service.',
            'content' => '<p>Direct booking on BookTala guarantees best rate parity, complimentary flexible check-in when available, and instant WhatsApp concierge support.</p>',
            'is_published' => true,
            'published_at' => now()->subDay(),
        ]);

        $response = $this->get(route('blog.show', $blog->slug));

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('<meta property="og:type" content="article">', $content);
        $this->assertStringContainsString('<meta property="article:published_time"', $content);
        $this->assertStringContainsString('"@type": "BlogPosting"', $content);
        $this->assertStringContainsString('Top 10 Benefits of Direct Booking vs OTAs in 2026', $content);
    }

    public function test_properties_catalog_contains_collection_schema_and_dynamic_geo_title(): void
    {
        $property = Property::create([
            'title' => 'The Admiralty Presidential Shortlet',
            'slug' => 'admiralty-presidential-shortlet',
            'description' => 'Serviced shortlet in Lekki.',
            'address' => 'Plot 10 Admiralty Way',
            'city' => 'Lekki',
            'state' => 'Lagos',
            'price_per_night' => 180000,
            'max_guests' => 4,
            'min_nights' => 1,
            'max_nights' => 30,
            'bedrooms' => 2,
            'bathrooms' => 2,
            'toilets' => 2,
            'status' => 'active',
        ]);

        $response = $this->get(route('properties.index'));

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('"@type": "CollectionPage"', $content);
        $this->assertStringContainsString('"@type": "ItemList"', $content);
        $this->assertStringContainsString('The Admiralty Presidential Shortlet', $content);
    }

    public function test_properties_catalog_handles_city_and_type_filter_seo_metadata(): void
    {
        $response = $this->get(route('properties.index', ['city' => 'Lekki', 'property_type' => 'penthouse']));

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('Luxury Penthouses in Lekki - BookTala', $content);
        $this->assertStringContainsString('Lekki, Lagos with 24/7 power', $content);
    }

    public function test_apartment_detail_renders_aggregaterating_and_reviews_when_present(): void
    {
        $user = User::factory()->create(['name' => 'Dr. Babatunde Cole']);
        $property = Property::create([
            'title' => 'Banana Island Executive Waterfront Villa',
            'slug' => 'banana-island-executive-waterfront-villa',
            'description' => 'Ultra high-end waterfront villa.',
            'address' => 'Ocean Drive, Banana Island',
            'city' => 'Ikoyi',
            'state' => 'Lagos',
            'price_per_night' => 450000,
            'max_guests' => 8,
            'min_nights' => 3,
            'max_nights' => 90,
            'bedrooms' => 4,
            'bathrooms' => 4,
            'toilets' => 5,
            'status' => 'active',
        ]);

        Review::create([
            'user_id' => $user->id,
            'property_id' => $property->id,
            'cleanliness_rating' => 5,
            'location_rating' => 5,
            'value_rating' => 5,
            'communication_rating' => 5,
            'overall_rating' => 5,
            'comment' => 'Exceptional hospitality and flawless 24/7 power backup.',
            'is_published' => true,
        ]);

        $response = $this->get(route('properties.show', $property->slug));

        $response->assertOk();
        $content = $response->getContent();

        $accommodation = $this->propertyStructuredData($content)['@graph'][0];
        $this->assertSame([
            '@type' => 'AggregateRating',
            'ratingValue' => 5,
            'reviewCount' => 1,
        ], $accommodation['aggregateRating']);
        $this->assertSame('Dr. Babatunde Cole', $accommodation['review'][0]['author']['name']);
        $this->assertSame('Exceptional hospitality and flawless 24/7 power backup.', $accommodation['review'][0]['reviewBody']);
    }

    public function test_blog_index_contains_collectionpage_and_itemlist_schema(): void
    {
        Blog::create([
            'title' => 'Top Lagos Restaurants Near Lekki Shortlets',
            'slug' => 'top-lagos-restaurants-lekki',
            'excerpt' => 'Our curated culinary guide for guests.',
            'content' => 'Gourmet dining options.',
            'is_published' => true,
            'published_at' => now()->subDays(2),
        ]);

        $response = $this->get(route('blog.index'));

        $response->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('"@type": "CollectionPage"', $content);
        $this->assertStringContainsString('"@type": "ItemList"', $content);
        $this->assertStringContainsString('Top Lagos Restaurants Near Lekki Shortlets', $content);
    }

    public function test_faq_and_blog_pages_include_voice_search_speakable_specification(): void
    {
        $faqResponse = $this->get(route('pages.faq'));
        $faqResponse->assertOk();
        $this->assertStringContainsString('"@type": "SpeakableSpecification"', $faqResponse->getContent());
        $this->assertStringContainsString('.aeo-answer-capsule', $faqResponse->getContent());

        $blog = Blog::create([
            'title' => 'Voice Assistant Enabled Travel Tips',
            'slug' => 'voice-assistant-travel-tips',
            'excerpt' => 'A guide for modern voice-guided travel.',
            'content' => 'Content here.',
            'is_published' => true,
            'published_at' => now()->subDay(),
        ]);

        $blogResponse = $this->get(route('blog.show', $blog->slug));
        $blogResponse->assertOk();
        $this->assertStringContainsString('"@type": "SpeakableSpecification"', $blogResponse->getContent());
        $this->assertStringContainsString('.blog-headline', $blogResponse->getContent());
    }

    private function propertyStructuredData(string $content): array
    {
        $this->assertSame(1, preg_match('/<script type="application\/ld\+json" id="property-structured-data">(.*?)<\/script>/s', $content, $matches));

        return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
