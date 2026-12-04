<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Amenity;
use App\Models\Blog;
use App\Models\HomepageSection;
use App\Models\Property;
use App\Models\Review;

class HomeController extends Controller
{
    public function index()
    {
        $activeDestinations = Property::active()
            ->selectRaw('MIN(TRIM(city)) as city, COUNT(*) as listing_count')
            ->groupByRaw('LOWER(TRIM(city))')
            ->orderByRaw('LOWER(TRIM(city))')
            ->toBase()
            ->get();
        $activePropertyCount = $activeDestinations->sum('listing_count');
        $destinations = $activeDestinations->filter(fn ($destination) => filled($destination->city));

        $featuredProperties = Property::active()
            ->featured()
            ->with(['images', 'primaryImage', 'amenities'])
            ->withCount(['reviews' => function ($q) {
                $q->where('is_published', true);
            }])
            ->withAvg(['reviews' => function ($q) {
                $q->where('is_published', true);
            }], 'overall_rating')
            ->take(8)
            ->get();

        $recentReviews = Review::with(['user', 'property'])
            ->where('is_published', true)
            ->latest()
            ->take(6)
            ->get();

        $amenities = Amenity::all()->groupBy('category');

        $recentBlogs = Blog::published()
            ->latest()
            ->take(3)
            ->get();

        $sections = HomepageSection::orderBy('order')->get();
        $rateListings = $sections->firstWhere('section_key', 'pricing')?->is_visible
            ? Property::active()
                ->where('price_per_night', '>', 0)
                ->orderByDesc('bedrooms')
                ->orderBy('price_per_night')
                ->orderBy('id')
                ->limit(4)
                ->get(['title', 'slug', 'unit_code', 'city', 'bedrooms', 'price_per_night'])
            : collect();

        return view('public.home', compact('featuredProperties', 'recentReviews', 'amenities', 'recentBlogs', 'sections', 'destinations', 'activePropertyCount', 'rateListings'));
    }
}
