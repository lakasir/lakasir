<?php

namespace App\Models\Tenants;

use App\Traits\BelongsToCompany;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * @mixin IdeHelperProduct
 *
 * @property-read float|string|null $available_stock From scopeWithAvailableStock()
 * @property-read array<int, string> $hero_images The relative paths; stored comma-separated in the raw column
 * @property-write array<int, string>|Collection<int, string>|null $hero_images
 * @property-read string $hero_image The URL of the first hero image, or the placeholder
 * @property array $heroImages The array of relative paths (via accessor; same as $hero_images)
 * @property string $heroImage The URL of the first hero image (accessor)
 * @property array $heroImagesUrl The array of full URLs (accessor)
 */
class Product extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    /**
     * The image a product without a photo shows. Inline, so it needs no route
     * and no third-party host.
     */
    public const PLACEHOLDER_IMAGE = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 200 200'%3E%3Crect width='200' height='200' fill='%23F3F4F6'/%3E%3Cpath d='M40 140l35-45 25 32 20-25 40 38z' fill='%23D1D5DB'/%3E%3Ccircle cx='70' cy='70' r='14' fill='%23D1D5DB'/%3E%3C/svg%3E";

    protected $guarded = ['id', 'hero_images_url', 'expired'];

    protected $appends = ['hero_image'];

    private int $expiredDay = 20;

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<Stock, $this> */
    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class)
            ->where('is_ready', 1);
    }

    /**
     * Does selling this product take stock out of the shelf? A non-stock
     * product and a service have nothing to count, whatever their stock
     * column says.
     */
    public function tracksStock(): bool
    {
        return ! $this->is_non_stock && $this->type !== 'service';
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class)
            ->where('user_id', Filament::auth()->id());
    }

    /**
     * The same window as stockLatestCalculateIn(), as an aggregate column, so a
     * whole grid of products costs one query instead of one per card.
     */
    public function scopeWithAvailableStock(Builder $query): Builder
    {
        $method = Setting::get('selling_method', config('setting.selling_method'));

        return $query->withSum(
            ['stocks as available_stock' => function (Builder $stocks) use ($method) {
                $stocks->where('type', 'in');

                if ($method !== 'normal') {
                    $stocks->where('stock', '>', 0);
                }
            }],
            'stock',
        );
    }

    /**
     * The signed-in cashier's cart line for this product. Reads the eager-loaded
     * relation when the grid loaded it, so rendering a card costs no query.
     */
    /**
     * Stock on hand, from a list that already aggregated it when possible.
     */
    public function cartStockAvailable(): float
    {
        return (float) $this->stock_calculate;
    }

    public function cartItemForCashier(): ?CartItem
    {
        if ($this->relationLoaded('cartItems')) {
            return $this->cartItems->first();
        }

        return $this->cartItems()->first();
    }

    public function scopeStockLatestCalculateIn()
    {
        // Read once: the scope runs for every product a recalculated batch
        // touches, and each read is a cache hit or a query.
        $method = Setting::get('selling_method', config('setting.selling_method'));
        $usingFifoPrice = $method == 'fifo';
        $usingNormalPrice = $method == 'normal';
        $usingLifoPrice = $method == 'lifo';

        return $this
            ->stocks()
            ->where('type', 'in')
            ->when($usingNormalPrice, fn (Builder $query) => $query->newestFirst())
            ->when($usingFifoPrice, fn (Builder $query) => $query
                ->where('stock', '>', 0)
                ->orderBy('created_at')->orderBy('date'))
            ->when($usingLifoPrice, fn (Builder $query) => $query
                ->where('stock', '>', 0)
                ->orderByDesc('created_at')->orderByDesc('date'));
    }

    public function stockCalculate(): Attribute
    {
        return Attribute::make(
            get: function () {
                // A list that ran withAvailableStock() already has the number.
                if (array_key_exists('available_stock', $this->attributes)) {
                    return (float) ($this->attributes['available_stock'] ?? 0);
                }

                return $this
                    ->stockLatestCalculateIn()
                    ->sum('stock');
            },
            set: fn ($value) => $value
        );
    }

    public function initialPriceCalculate(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->firstStockOfWindow()?->initial_price ?? $this->initial_price ?? 0,
            set: fn ($value) => $value
        );
    }

    public function sellingPriceCalculate(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->firstStockOfWindow()?->currentSellingPrice() ?? $this->selling_price ?? 0,
            set: fn ($value) => $value
        );
    }

    /**
     * The batch the price comes from: the first row of the same window
     * stockCalculate() sums. One query, shared by both price accessors for
     * the length of the request.
     */
    private function firstStockOfWindow(): ?Stock
    {
        return once(fn () => $this->stockLatestCalculateIn()->first());
    }

    public function sellingPriceLabelCalculate(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                return Number::currency($this->initial_price, Setting::get('currency', 'IDR'));
            },
            set: fn ($value) => $value
        );
    }

    /**
     * Accessor for hero_images: returns an array of relative paths.
     * The DB column stores comma-separated relative paths.
     */
    public function heroImages(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value ? Str::of($value)->explode(',')->toArray() : [],
            set: fn ($value) => $value ? Arr::join(is_array($value) ? $value : $value->toArray(), ',') : null
        );
    }

    /**
     * Accessor for hero_images_url: returns an array of full URLs computed from relative paths.
     * Passes through absolute URLs unchanged for backward compatibility with legacy data.
     */
    public function heroImagesUrl(): Attribute
    {
        return Attribute::make(
            get: function () {
                $uploadDisk = config('filesystems.upload_disk');

                return Arr::map($this->hero_images, function ($path) use ($uploadDisk) {
                    if (Str::startsWith($path, ['http://', 'https://'])) {
                        return $path;
                    }

                    return Storage::disk($uploadDisk)->url($path);
                });
            }
        );
    }

    public function netProfit(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->selling_price - $this->initial_price
        );
    }

    public function scopeNearestExpiredProduct(Builder $builder)
    {
        return $builder->whereHas('stocks', function (Builder $builder) {
            $nearestExpired = now()->addDay($this->expiredDay);

            return $builder
                ->where('stock', '>', 0)
                ->whereDate('expired', '<=', $nearestExpired);
        })->orderBy(Stock::query()
            ->selectRaw('MIN(expired)')
            ->whereColumn('stocks.product_id', 'products.id')
            ->where('is_ready', 1)
            ->where('stock', '>', 0));
    }

    public function expiredStock(): Attribute
    {
        return Attribute::make(
            get: function () {
                $nearestExpired = now()->addDay($this->expiredDay);

                return $this
                    ->stocks()
                    ->where('stock', '>', 0)
                    ->whereDate('expired', '<=', $nearestExpired)->orderBy('expired')->first();
            }
        );
    }

    public function hasExpiredStock(): Attribute
    {
        return Attribute::make(
            get: function () {
                $nearestExpired = now()->addDay($this->expiredDay);

                return $this->stocks()
                    ->where('stock', '>', 0)
                    ->whereDate('expired', '<=', $nearestExpired)->exists();
            }
        );
    }

    public function setExpiredDay(int $day)
    {
        $this->expiredDay = $day;

        return $this;
    }

    /**
     * Products whose name, SKU or active barcode contains the term. The three
     * live in two tables, so the rule is kept here instead of in each form.
     */
    public function scopeMatchingSearch(Builder $query, ?string $term): Builder
    {
        return $query->when(filled($term), fn (Builder $query) => $query->where(function (Builder $query) use ($term) {
            $query->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%")
                ->orWhereHas('barcodes', fn (Builder $barcodes) => $barcodes
                    ->where('code', 'like', "%{$term}%")
                    ->where('is_active', true));
        }));
    }

    /**
     * Accessor for heroImage: returns the full URL of the first hero image.
     * Passes through absolute URLs unchanged for backward compatibility with legacy data.
     */
    public function heroImage(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->hero_images && count($this->hero_images) > 0) {
                    $path = $this->hero_images[0];
                    if (Str::startsWith($path, ['http://', 'https://'])) {
                        return $path;
                    }
                    $uploadDisk = config('filesystems.upload_disk');

                    return Storage::disk($uploadDisk)->url($path);
                }

                // Inline pixels, so a shop with no internet still shows one.
                return self::PLACEHOLDER_IMAGE;
            }
        );
    }

    public function sellingDetails(): HasMany
    {
        return $this->hasMany(SellingDetail::class);
    }

    public function scopeInActivate(Builder $builder): Builder
    {
        return $builder->where('show', false);
    }

    /** @return HasMany<PriceUnit, $this> */
    public function priceUnits(): HasMany
    {
        return $this->hasMany(PriceUnit::class);
    }

    public function scopeInStock(Builder $builder): Builder
    {
        return $builder->where(function ($query) {
            $query->whereHas('stocks', function ($query) {
                $query->where('is_ready', 1)
                    ->where('type', 'in')
                    ->where('stock', '>', 0);
            })
                ->orWhere('is_non_stock', true);
        });
    }

    /**
     * Get all barcodes associated with the product.
     *
     * @return HasMany<Barcode, $this>
     */
    public function barcodes(): HasMany
    {
        return $this->hasMany(Barcode::class);
    }

    /**
     * Get the primary and active barcode(s) for the product.
     *
     * @return HasMany<Barcode, $this>
     */
    public function primaryBarcode(): HasMany
    {
        return $this->hasMany(Barcode::class)->where('type', 'primary')->where('is_active', true);
    }

    /**
     * Find a product by searching for its barcode or SKU.
     *
     * It first attempts to find the product via an active barcode,
     * then falls back to searching by the product's SKU.
     *
     * @param  string  $code  The barcode or SKU string to search for.
     * @return ?Product The product model, or null if not found.
     */
    public static function findByBarcodeOrSku(string $code): ?Product
    {
        $product = Barcode::findProductByCode($code);

        if ($product) {
            return $product;
        }

        return static::where('sku', $code)->first();
    }
}
