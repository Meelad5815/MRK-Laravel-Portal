<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SellerIntelligenceController extends Controller
{

    public function createExtensionToken(Request $request)
    {
        abort_unless(Schema::hasTable('seller_extension_tokens'), 503, 'Extension token storage migration is pending.');
        $plainToken = bin2hex(random_bytes(32));
        DB::transaction(function () use ($request, $plainToken) {
            DB::table('seller_extension_tokens')->where('user_id', $request->user()->id)
                ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            DB::table('seller_extension_tokens')->insert([
                'user_id' => $request->user()->id, 'token_hash' => hash('sha256', $plainToken),
                'label' => 'MRK Daraz Chrome Extension', 'expires_at' => now()->addYear(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return back()->with('seller_extension_token_once', $plainToken)
            ->with('success', 'Extension token created. Copy it now; it will not be shown again.');
    }

    public function revokeExtensionToken(Request $request)
    {
        if (Schema::hasTable('seller_extension_tokens')) {
            DB::table('seller_extension_tokens')->where('user_id', $request->user()->id)
                ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        }
        return back()->with('success', 'Active Seller Intelligence extension tokens revoked.');
    }

    public function syncExtension(Request $request)
    {
        abort_unless(Schema::hasTable('seller_extension_tokens') && Schema::hasTable('seller_products'), 503, 'Seller Intelligence setup is not complete.');
        $authorization = (string) $request->header('Authorization');
        $plainToken = str_starts_with($authorization, 'Bearer ') ? substr($authorization, 7) : '';
        abort_if(!preg_match('/^[a-f0-9]{64}$/', $plainToken), 401, 'Missing or invalid bearer token.');
        $token = DB::table('seller_extension_tokens')->where('token_hash', hash('sha256', $plainToken))->whereNull('revoked_at')->first();
        abort_if(!$token || ($token->expires_at && now()->greaterThan($token->expires_at)), 401, 'Extension token is invalid, expired or revoked.');

        $payload = $request->validate([
            'products' => ['required', 'array', 'min:1', 'max:100'],
            'products.*.title' => ['required', 'string', 'max:300'],
            'products.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'products.*.rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'products.*.reviewCount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'products.*.soldCount' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'products.*.sellersSeen' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'products.*.searchKeyword' => ['nullable', 'string', 'max:180'],
            'products.*.resultPosition' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'products.*.seller' => ['nullable', 'string', 'max:120'],
            'products.*.url' => ['nullable', 'url', 'max:2000'],
            'products.*.imageUrl' => ['nullable', 'url', 'max:2000'],
            'products.*.capturedAt' => ['nullable', 'date'],
            'products.*.sourcePage' => ['nullable', 'url', 'max:2000'],
        ]);

        foreach ($payload['products'] as $item) {
            foreach (['url', 'sourcePage'] as $field) {
                if (!empty($item[$field])) {
                    $host = strtolower((string) parse_url($item[$field], PHP_URL_HOST));
                    if ($host !== 'daraz.pk' && !str_ends_with($host, '.daraz.pk')) {
                        return response()->json(['message' => 'Only Daraz Pakistan listing and source URLs are accepted.'], 422);
                    }
                }
            }
        }

        $sellerNames = array_filter(array_map(fn ($item) => mb_strtolower(trim((string) ($item['seller'] ?? ''))), $payload['products']));
        $sellersSeen = count(array_unique($sellerNames));
        $sellersSeen = max($sellersSeen, (int) collect($payload['products'])->max('sellersSeen'));
        $received = 0;
        DB::transaction(function () use ($payload, $token, $sellersSeen, &$received) {
            foreach ($payload['products'] as $position => $item) {
                $url = $item['url'] ?? null;
                $product = $url ? DB::table('seller_products')->where('user_id', $token->user_id)->where('product_url', $url)->first() : null;
                if ($product) {
                    $productId = $product->id;
                } else {
                    $productId = DB::table('seller_products')->insertGetId([
                        'user_id' => $token->user_id, 'marketplace_code' => 'daraz_pk',
                        'external_product_id' => ($url && preg_match('/-i(\\d+)(?:-s\\d+)?\\.html/i', $url, $matches)) ? $matches[1] : null,
                        'title' => mb_substr($item['title'], 0, 180), 'product_url' => $url,
                        'image_url' => $item['imageUrl'] ?? null, 'currency_code' => 'PKR',
                        'source_status' => 'user_input', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $huntingMetrics = $this->huntingMetrics($productId, $item, $sellersSeen);
                DB::table('seller_product_observations')->insert(array_merge([
                    'product_id' => $productId, 'observed_at' => now(),
                    'price' => $item['price'] ?? null, 'rating' => $item['rating'] ?? null,
                    'review_count' => $item['reviewCount'] ?? null, 'currency_code' => 'PKR',
                    'metric_status' => (!empty($huntingMetrics['sales_7d_estimate']) || !empty($huntingMetrics['sales_30d_estimate'])) ? 'estimated' : 'user_input',
                    'methodology' => 'Visible Daraz fields are browser-captured. Weekly/monthly sales velocity and demand band are estimates derived only from changes in cumulative sold count across dated scans; no third-party sales feed or organic rank is claimed.',
                    'raw_reference' => json_encode(['source' => 'MRK Daraz Chrome Extension direct sync', 'scan_position' => $position + 1, 'seller' => $item['seller'] ?? null, 'source_page' => $item['sourcePage'] ?? null, 'captured_at' => $item['capturedAt'] ?? null, 'sold_count_basis' => 'visible cumulative sold text; period sales require a prior dated observation'], JSON_UNESCAPED_SLASHES),
                    'created_at' => now(), 'updated_at' => now(),
                ], $huntingMetrics));
                DB::table('seller_competitor_listings')->insert([
                    'user_id' => $token->user_id, 'product_id' => $productId, 'marketplace_code' => 'daraz_pk',
                    'seller_name' => $item['seller'] ?? null, 'listing_title' => mb_substr($item['title'], 0, 180),
                    'listing_url' => $url, 'price' => $item['price'] ?? null, 'currency_code' => 'PKR',
                    'metric_status' => 'user_input', 'observed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $received++;
            }
            DB::table('seller_extension_tokens')->where('id', $token->id)->update(['last_used_at' => now(), 'updated_at' => now()]);
        });
        return response()->json(['ok' => true, 'received' => $received, 'message' => 'Visible Daraz listing observations synced to your private workspace.']);
    }


    /**
     * Derive sales velocity only from two dated cumulative sold-count observations.
     * A first scan is a baseline, not a sales estimate.
     */
    private function huntingMetrics(int $productId, array $item, int $sellersSeen): array
    {
        if (!Schema::hasColumn('seller_product_observations', 'sold_count')) {
            return [];
        }

        $soldCount = isset($item['soldCount']) ? (int) $item['soldCount'] : null;
        $sales7d = $soldCount !== null ? $this->estimatePeriodSales($productId, $soldCount, 7, 6, 10) : null;
        $sales30d = $soldCount !== null ? $this->estimatePeriodSales($productId, $soldCount, 30, 27, 34) : null;
        $weeklyVelocity = $sales7d ?? ($sales30d !== null ? ($sales30d / 30) * 7 : null);
        $score = null;
        $band = null;

        if ($weeklyVelocity !== null) {
            $score = $weeklyVelocity <= 2 ? 1 : ($weeklyVelocity <= 5 ? 2 : ($weeklyVelocity <= 15 ? 3 : ($weeklyVelocity <= 50 ? 4 : 5)));
            $band = [1 => 'Low', 2 => 'Below average', 3 => 'Average', 4 => 'High', 5 => 'Very high'][$score];
        }

        $metrics = [
            'sold_count' => $soldCount,
            'sellers_seen' => $sellersSeen > 0 ? $sellersSeen : (isset($item['sellersSeen']) ? (int) $item['sellersSeen'] : null),
            'sales_7d_estimate' => $sales7d,
            'sales_30d_estimate' => $sales30d,
            'demand_score' => $score,
            'demand_band' => $band,
        ];

        if (Schema::hasColumn('seller_product_observations', 'search_keyword')) {
            $metrics['search_keyword'] = isset($item['searchKeyword']) ? mb_substr(trim($item['searchKeyword']), 0, 180) : null;
            $metrics['result_position'] = isset($item['resultPosition']) ? (int) $item['resultPosition'] : null;
        }

        return $metrics;
    }

    private function estimatePeriodSales(int $productId, int $currentSoldCount, int $periodDays, int $minimumDays, int $maximumDays): ?int
    {
        $baseline = DB::table('seller_product_observations')
            ->where('product_id', $productId)
            ->whereNotNull('sold_count')
            ->where('observed_at', '<=', now()->subDays($periodDays))
            ->orderByDesc('observed_at')
            ->orderByDesc('id')
            ->first(['sold_count', 'observed_at']);

        if (!$baseline) {
            return null;
        }

        $baselineAt = Carbon::parse($baseline->observed_at);
        $elapsedDays = $baselineAt->diffInHours(now()) / 24;
        if ($elapsedDays < $minimumDays || $elapsedDays > $maximumDays) {
            return null;
        }

        $delta = $currentSoldCount - (int) $baseline->sold_count;
        if ($delta < 0) {
            return null;
        }

        return (int) round(($delta / $elapsedDays) * $periodDays);
    }


    public function syncKeyword(Request $request)
    {
        abort_unless(Schema::hasTable('seller_extension_tokens') && Schema::hasTable('seller_keyword_metrics'), 503, 'Seller Intelligence database setup is not complete.');
        abort_unless(Schema::hasColumn('seller_keyword_metrics', 'results_count'), 503, 'Keyword tracking migration is pending.');

        $authorization = (string) $request->header('Authorization');
        $plainToken = str_starts_with($authorization, 'Bearer ') ? substr($authorization, 7) : '';
        abort_if(!preg_match('/^[a-f0-9]{64}$/', $plainToken), 401, 'Missing or invalid bearer token.');
        $token = DB::table('seller_extension_tokens')->where('token_hash', hash('sha256', $plainToken))->whereNull('revoked_at')->first();
        abort_if(!$token || ($token->expires_at && now()->greaterThan($token->expires_at)), 401, 'Extension token is invalid, expired or revoked.');

        $data = $request->validate([
            'keyword' => ['required', 'string', 'max:180'],
            'resultsCount' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'sellersSeen' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'sourcePage' => ['required', 'url', 'max:2000'],
            'capturedAt' => ['nullable', 'date'],
        ]);

        $host = strtolower((string) parse_url($data['sourcePage'], PHP_URL_HOST));
        abort_unless($host === 'daraz.pk' || str_ends_with($host, '.daraz.pk'), 422, 'Only Daraz Pakistan search pages are accepted.');

        DB::table('seller_keyword_metrics')->insert([
            'user_id' => $token->user_id,
            'marketplace_code' => 'daraz_pk',
            'keyword' => trim($data['keyword']),
            'search_volume' => null,
            'results_count' => $data['resultsCount'] ?? null,
            'sellers_seen' => $data['sellersSeen'] ?? null,
            'competition_score' => null,
            'currency_code' => 'PKR',
            'metric_status' => 'observed',
            'methodology' => 'Observed Daraz search page capture. Visible result count and seller coverage are scan-level observations, not search volume or a complete marketplace competition census.',
            'observed_at' => isset($data['capturedAt']) ? Carbon::parse($data['capturedAt']) : now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('seller_extension_tokens')->where('id', $token->id)->update(['last_used_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true, 'keyword' => trim($data['keyword']), 'message' => 'Observed keyword search saved. Search volume remains unavailable without an authorized source.']);
    }

    public function index(Request $request)
    {
        if (!Schema::hasTable('seller_products')) {
            return view('seller-intelligence-pending');
        }

        $userId = $request->user()->id;
        $hasHuntingMetrics = Schema::hasColumn('seller_product_observations', 'sold_count');
        $hasKeywordRank = Schema::hasColumn('seller_product_observations', 'search_keyword');
        if ($hasHuntingMetrics) {
            $latestObservationIds = DB::table('seller_product_observations')
                ->selectRaw('product_id, MAX(id) as latest_observation_id')
                ->groupBy('product_id');
            $products = DB::table('seller_products as p')
                ->leftJoinSub($latestObservationIds, 'latest', 'latest.product_id', '=', 'p.id')
                ->leftJoin('seller_product_observations as o', 'o.id', '=', 'latest.latest_observation_id')
                ->where('p.user_id', $userId)
                ->select('p.*', 'o.price as latest_price', 'o.sold_count as latest_sold_count', 'o.sellers_seen as latest_sellers_seen', 'o.sales_7d_estimate as latest_sales_7d', 'o.sales_30d_estimate as latest_sales_30d', 'o.demand_score as latest_demand_score', 'o.demand_band as latest_demand_band')
                ->addSelect(DB::raw($hasKeywordRank ? 'o.search_keyword as latest_search_keyword' : 'NULL as latest_search_keyword'))
                ->addSelect(DB::raw($hasKeywordRank ? 'o.result_position as latest_result_position' : 'NULL as latest_result_position'))
                ->latest('p.created_at')->limit(100)->get();
        } else {
            $products = DB::table('seller_products')->where('user_id', $userId)->latest()->limit(100)->get();
        }
        $watchlist = DB::table('seller_watchlist_items as w')->join('seller_products as p', 'p.id', '=', 'w.product_id')
            ->where('w.user_id', $userId)->select('w.id as watch_id', 'w.note', 'p.*')->latest('w.created_at')->limit(100)->get();
        $competitors = DB::table('seller_competitor_listings')->where('user_id', $userId)->latest('observed_at')->limit(100)->get();
        $keywords = DB::table('seller_keyword_metrics')->where('user_id', $userId)->latest('observed_at')->limit(100)->get();
        $projects = DB::table('seller_research_projects')->where('user_id', $userId)->latest()->limit(100)->get();
        $counts = [
            'products' => DB::table('seller_products')->where('user_id', $userId)->count(),
            'watchlist' => DB::table('seller_watchlist_items')->where('user_id', $userId)->count(),
            'competitors' => DB::table('seller_competitor_listings')->where('user_id', $userId)->count(),
            'keywords' => DB::table('seller_keyword_metrics')->where('user_id', $userId)->count(),
            'projects' => DB::table('seller_research_projects')->where('user_id', $userId)->count(),
        ];

        $marketSnapshot = DB::table('seller_product_observations as o')
            ->join('seller_products as p', 'p.id', '=', 'o.product_id')
            ->where('p.user_id', $userId)
            ->selectRaw('COUNT(o.id) as observations, AVG(o.price) as average_price, MIN(o.price) as minimum_price, MAX(o.price) as maximum_price, AVG(o.rating) as average_rating, AVG(o.review_count) as average_reviews')
            ->first();

        $competitorSnapshot = DB::table('seller_competitor_listings')
            ->where('user_id', $userId)
            ->selectRaw('COUNT(*) as listings, COUNT(DISTINCT seller_name) as distinct_sellers, AVG(price) as average_price, MIN(price) as minimum_price, MAX(price) as maximum_price')
            ->first();

        $sellerLeaders = DB::table('seller_competitor_listings')
            ->where('user_id', $userId)
            ->selectRaw('seller_name, COUNT(*) as listing_count, AVG(price) as average_price, MIN(price) as minimum_price, MAX(price) as maximum_price')
            ->groupBy('seller_name')
            ->orderByDesc('listing_count')
            ->orderBy('seller_name')
            ->limit(10)
            ->get();

        return view('seller-intelligence', compact('products', 'watchlist', 'competitors', 'keywords', 'projects', 'counts', 'marketSnapshot', 'competitorSnapshot', 'sellerLeaders', 'hasHuntingMetrics'));
    }

    public function storeProduct(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:120'],
            'product_url' => ['nullable', 'url', 'max:2000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'review_count' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'competition_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $id = DB::table('seller_products')->insertGetId([
            'user_id' => $request->user()->id, 'marketplace_code' => 'daraz_pk',
            'title' => $data['title'], 'category' => $data['category'] ?? null,
            'brand' => $data['brand'] ?? null, 'product_url' => $data['product_url'] ?? null,
            'currency_code' => 'PKR', 'source_status' => 'user_input',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if (collect(['price', 'rating', 'review_count', 'competition_score'])->contains(fn ($key) => isset($data[$key]))) {
            DB::table('seller_product_observations')->insert([
                'product_id' => $id, 'price' => $data['price'] ?? null,
                'rating' => $data['rating'] ?? null, 'review_count' => $data['review_count'] ?? null,
                'competition_score' => $data['competition_score'] ?? null,
                'currency_code' => 'PKR', 'metric_status' => 'user_input',
                'methodology' => 'Values manually entered by the account owner; not verified marketplace metrics.',
                'observed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return back()->with('success', 'Product saved to your private research database.');
    }

    public function deleteProduct(Request $request, int $product)
    {
        DB::table('seller_products')->where('id', $product)->where('user_id', $request->user()->id)->delete();
        return back()->with('success', 'Product removed from your research database.');
    }

    public function addWatchlist(Request $request)
    {
        $data = $request->validate(['product_id' => ['required', 'integer', Rule::exists('seller_products', 'id')->where('user_id', $request->user()->id)], 'note' => ['nullable', 'string', 'max:1000']]);
        DB::table('seller_watchlist_items')->updateOrInsert(
            ['user_id' => $request->user()->id, 'product_id' => $data['product_id']],
            ['note' => $data['note'] ?? null, 'created_at' => now(), 'updated_at' => now()]
        );
        return back()->with('success', 'Product added to your watchlist.');
    }

    public function removeWatchlist(Request $request, int $watch)
    {
        DB::table('seller_watchlist_items')->where('id', $watch)->where('user_id', $request->user()->id)->delete();
        return back()->with('success', 'Watchlist item removed.');
    }

    public function storeCompetitor(Request $request)
    {
        $data = $request->validate([
            'listing_title' => ['required', 'string', 'max:180'], 'seller_name' => ['nullable', 'string', 'max:120'],
            'listing_url' => ['nullable', 'url', 'max:2000'], 'price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'product_id' => ['nullable', 'integer', Rule::exists('seller_products', 'id')->where('user_id', $request->user()->id)],
        ]);
        DB::table('seller_competitor_listings')->insert([
            'user_id' => $request->user()->id, 'product_id' => $data['product_id'] ?? null,
            'marketplace_code' => 'daraz_pk', 'seller_name' => $data['seller_name'] ?? null,
            'listing_title' => $data['listing_title'], 'listing_url' => $data['listing_url'] ?? null,
            'price' => $data['price'] ?? null, 'currency_code' => 'PKR',
            'metric_status' => 'user_input', 'observed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'Competitor observation saved with manual-data provenance.');
    }

    public function storeKeyword(Request $request)
    {
        $data = $request->validate([
            'keyword' => ['required', 'string', 'max:180'],
            'search_volume' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'competition_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'methodology' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::table('seller_keyword_metrics')->insert([
            'user_id' => $request->user()->id, 'marketplace_code' => 'daraz_pk',
            'keyword' => $data['keyword'], 'search_volume' => $data['search_volume'] ?? null,
            'competition_score' => $data['competition_score'] ?? null, 'currency_code' => 'PKR',
            'metric_status' => 'user_input', 'methodology' => $data['methodology'] ?? 'Manually entered by user; not a verified search-volume feed.',
            'observed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'Keyword saved. Metrics are labelled as user-entered.');
    }


    public function storeProject(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:4000'],
        ]);
        DB::table('seller_research_projects')->insert([
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'marketplace_code' => 'daraz_pk',
            'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'Research project created.');
    }

    public function updateProjectStatus(Request $request, int $project)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'archived'])]]);
        DB::table('seller_research_projects')->where('id', $project)
            ->where('user_id', $request->user()->id)
            ->update(['status' => $data['status'], 'updated_at' => now()]);
        return back()->with('success', 'Project status updated.');
    }

    public function askAssistant(Request $request)
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:500']]);
        $userId = $request->user()->id;
        $question = mb_strtolower($data['question']);
        $products = DB::table('seller_products')->where('user_id', $userId)->count();
        $watchlist = DB::table('seller_watchlist_items')->where('user_id', $userId)->count();
        $competitors = DB::table('seller_competitor_listings')->where('user_id', $userId)->count();
        $keywords = DB::table('seller_keyword_metrics')->where('user_id', $userId)->count();
        $projects = DB::table('seller_research_projects')->where('user_id', $userId)->count();

        if (preg_match('/keyword|search volume|کی.?ورڈ|لفظ/u', $question)) {
            $answer = "آپ کے workspace میں {$keywords} محفوظ keywords ہیں۔ Search volume صرف اسی وقت verified سمجھیں جب واضح اور قابلِ اعتماد source موجود ہو۔ فی الحال دستی اندراجات کو Daraz کی حقیقی demand نہ سمجھیں۔";
        } elseif (preg_match('/competitor|seller|مقابل/u', $question)) {
            $answer = "آپ نے {$competitors} competitor observations محفوظ کی ہیں۔ یہ آپ کے اپنے مشاہدات ہیں، پورے Daraz marketplace کا مکمل sample نہیں۔ قیمتوں کا تقابل ایک ہی وقت اور یکساں specification پر کریں۔";
        } elseif (preg_match('/watch|track|نگرانی/u', $question)) {
            $answer = "آپ کی watchlist میں {$watchlist} products ہیں۔ Price history بنانے کے لیے نئی تاریخ کے ساتھ نئی observation محفوظ کریں؛ اس وقت خودکار background scraping فعال نہیں۔";
        } elseif (preg_match('/project|منصوب/u', $question)) {
            $answer = "آپ کے پاس {$projects} research projects ہیں۔ ہر project کو ایک niche یا product category کے لیے رکھیں اور متعلقہ products اور competitor observations کو اس کے ساتھ منظم کریں۔";
        } else {
            $answer = "آپ کے workspace کا خلاصہ: {$products} products، {$watchlist} watchlist items، {$competitors} competitor records، {$keywords} keywords اور {$projects} research projects۔ یہ جواب آپ کے محفوظ Laravel ڈیٹا پر مبنی rule-based analysis ہے؛ کوئی external AI model اس وقت منسلک نہیں۔";
        }
        return back()->with('assistant_question', $data['question'])->with('assistant_answer', $answer);
    }


    public function importScan(Request $request)
    {
        $request->validate(['scan_file' => ['required', 'file', 'max:5120']]);
        $payload = json_decode(file_get_contents($request->file('scan_file')->getRealPath()), true);

        if (!is_array($payload) || !is_array($payload['products'] ?? null)) {
            return back()->withErrors(['scan_file' => 'Invalid MRK scan JSON. Please upload the JSON export from the MRK Daraz extension.']);
        }

        $validator = Validator::make($payload, [
            'products' => ['required', 'array', 'min:1', 'max:100'],
            'products.*.title' => ['required', 'string', 'max:300'],
            'products.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'products.*.rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'products.*.reviewCount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'products.*.soldCount' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'products.*.sellersSeen' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'products.*.searchKeyword' => ['nullable', 'string', 'max:180'],
            'products.*.resultPosition' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'products.*.seller' => ['nullable', 'string', 'max:120'],
            'products.*.url' => ['nullable', 'url', 'max:2000'],
            'products.*.imageUrl' => ['nullable', 'url', 'max:2000'],
            'products.*.capturedAt' => ['nullable', 'date'],
            'products.*.sourcePage' => ['nullable', 'url', 'max:2000'],
        ]);
        $data = $validator->validate();

        foreach ($data['products'] as $item) {
            foreach (['url', 'sourcePage'] as $urlField) {
                if (!empty($item[$urlField])) {
                    $host = strtolower((string) parse_url($item[$urlField], PHP_URL_HOST));
                    if ($host !== 'daraz.pk' && !str_ends_with($host, '.daraz.pk')) {
                        return back()->withErrors(['scan_file' => 'The scan contains a non-Daraz listing or source URL. No records were imported.']);
                    }
                }
            }
        }

        $userId = $request->user()->id;
        $sellerNames = array_filter(array_map(fn ($item) => mb_strtolower(trim((string) ($item['seller'] ?? ''))), $data['products']));
        $sellersSeen = count(array_unique($sellerNames));
        $sellersSeen = max($sellersSeen, (int) collect($data['products'])->max('sellersSeen'));
        $imported = 0;
        DB::transaction(function () use ($data, $userId, $sellersSeen, &$imported) {
            foreach ($data['products'] as $position => $item) {
                $url = $item['url'] ?? null;
                $existing = $url
                    ? DB::table('seller_products')->where('user_id', $userId)->where('product_url', $url)->first()
                    : null;

                $productId = $existing?->id;
                if (!$productId) {
                    $productId = DB::table('seller_products')->insertGetId([
                        'user_id' => $userId,
                        'marketplace_code' => 'daraz_pk',
                        'external_product_id' => ($url && preg_match('/-i(\\d+)(?:-s\\d+)?\\.html/i', $url, $matches)) ? $matches[1] : null,
                        'title' => mb_substr($item['title'], 0, 180),
                        'product_url' => $url,
                        'image_url' => $item['imageUrl'] ?? null,
                        'currency_code' => 'PKR',
                        'source_status' => 'user_input',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $reference = [
                    'source' => 'MRK Chrome Extension visible-page scan',
                    'scan_position' => $position + 1,
                    'source_page' => $item['sourcePage'] ?? null,
                    'captured_at' => $item['capturedAt'] ?? null,
                ];
                $huntingMetrics = $this->huntingMetrics($productId, $item, $sellersSeen);
                DB::table('seller_product_observations')->insert(array_merge([
                    'product_id' => $productId,
                    'observed_at' => now(),
                    'price' => $item['price'] ?? null,
                    'rating' => $item['rating'] ?? null,
                    'review_count' => $item['reviewCount'] ?? null,
                    'currency_code' => 'PKR',
                    'metric_status' => (!empty($huntingMetrics['sales_7d_estimate']) || !empty($huntingMetrics['sales_30d_estimate'])) ? 'estimated' : 'user_input',
                    'methodology' => 'Visible Daraz fields are browser-captured. Weekly/monthly sales velocity and demand band are estimates derived only from changes in cumulative sold count across dated scans; scan order is not organic rank.',
                    'raw_reference' => json_encode($reference, JSON_UNESCAPED_SLASHES),
                    'created_at' => now(),
                    'updated_at' => now(),
                ], $huntingMetrics));

                DB::table('seller_competitor_listings')->insert([
                    'user_id' => $userId,
                    'product_id' => $productId,
                    'marketplace_code' => 'daraz_pk',
                    'seller_name' => $item['seller'] ?? null,
                    'listing_title' => mb_substr($item['title'], 0, 180),
                    'listing_url' => $url,
                    'price' => $item['price'] ?? null,
                    'currency_code' => 'PKR',
                    'metric_status' => 'user_input',
                    'observed_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $imported++;
            }
        });

        return back()->with('success', "{$imported} Daraz listing observations imported from your browser scan.");
    }

    public function scoreOpportunity(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('seller_products', 'id')->where('user_id', $request->user()->id)],
            'purchase_cost' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'marketplace_fees' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'other_costs' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'competition_score' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $product = DB::table('seller_products')->where('id', $data['product_id'])
            ->where('user_id', $request->user()->id)->first();
        $latest = DB::table('seller_product_observations')->where('product_id', $product->id)
            ->orderByDesc('observed_at')->orderByDesc('id')->first();

        if (!$latest || $latest->price === null || (float) $latest->price <= 0) {
            return back()->withErrors(['product_id' => 'This product has no captured selling price. Import a Daraz scan or save a price first.']);
        }

        $selling = (float) $latest->price;
        $purchase = (float) $data['purchase_cost'];
        $shipping = (float) ($data['shipping_cost'] ?? 0);
        $fees = (float) ($data['marketplace_fees'] ?? 0);
        $other = (float) ($data['other_costs'] ?? 0);
        $totalCost = $purchase + $shipping + $fees + $other;
        $profit = $selling - $totalCost;
        $margin = ($profit / $selling) * 100;
        $marginPoints = max(0, min(40, $margin));
        $ratingPoints = $latest->rating === null ? 0 : ((float) $latest->rating / 5) * 20;
        $competitionPoints = ((100 - (float) $data['competition_score']) / 100) * 25;
        $reviews = (int) ($latest->review_count ?? 0);
        $reviewPoints = $reviews > 0 ? min(15, log10($reviews + 1) * 5) : 0;
        $score = (int) round($marginPoints + $ratingPoints + $competitionPoints + $reviewPoints);

        $methodology = sprintf(
            'User-entered costs: purchase PKR %.2f, shipping PKR %.2f, marketplace fees PKR %.2f, other costs PKR %.2f. Calculated unit profit PKR %.2f; margin %.2f%%; rule-based screening score %d/100. Weights: margin up to 40, listing rating up to 20, lower user-assessed competition up to 25, review-count signal up to 15. This is not a sales forecast or verified marketplace demand metric.',
            $purchase, $shipping, $fees, $other, $profit, $margin, $score
        );

        DB::table('seller_product_observations')->insert([
            'product_id' => $product->id, 'observed_at' => now(), 'price' => $selling,
            'rating' => $latest->rating, 'review_count' => $latest->review_count,
            'competition_score' => $data['competition_score'],
            'currency_code' => $latest->currency_code ?: 'PKR', 'metric_status' => 'user_input',
            'methodology' => $methodology, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('opportunity_result', sprintf(
            '%s — score %d/100; selling price PKR %s; total cost PKR %s; estimated unit profit PKR %s; margin %.2f%%. This screening score uses your inputs and visible listing signals only.',
            $product->title, $score, number_format($selling, 2), number_format($totalCost, 2), number_format($profit, 2), $margin
        ));
    }

    public function export(Request $request)
    {
        $rows = DB::table('seller_products')->where('user_id', $request->user()->id)->orderBy('id')->get(['title','category','brand','product_url','currency_code','source_status','created_at']);
        $callback = function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['title','category','brand','product_url','currency_code','source_status','created_at']);
            foreach ($rows as $row) fputcsv($out, (array) $row);
            fclose($out);
        };
        return Response::streamDownload($callback, 'mrk-seller-products.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
