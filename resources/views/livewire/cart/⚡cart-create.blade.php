<?php

use Livewire\Component;
use App\Models\Product;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\ValidationException;

new class extends Component
{
    public $products;
    public $order;
    public $orderItems = [];

    // ── HOLIDAY promo config (backend only, TIDAK bisa diubah dari FE) ─────────
    // TEST_MODE: true = paksa promo nyala (buat testing tengah malem dll)
    private const HOLIDAY_TEST_MODE = false;

    private const HOLIDAY_PRICE       = 40000;
    private const HOLIDAY_PRODUCT_IDS = [];

    public bool $holidayActive = false;

    // ── B1G1 RAINY DAYS (product 14, type 106) ─────────────────────────────────
    // Bayar 60K (harga product 14). Satu pembelian B1G1 = 2 baris order_item
    // (2 kode): High Angle (104) yang dibayar + 1 produk GRATIS pilihan customer
    // (Standar 2 Lembar / 4 Foto / 6 Foto) dari dropdown.
    private const B1G1_PRODUCT = 14;

    private const B1G1_LINES_PER_UNIT = 2;

    private const B1G1_HIGHANGLE_PRINT_TYPE = 104;

    /** @var array<int, int> */
    private const B1G1_FREE_PRODUCT_IDS = [1, 2, 3];

    private const BTS_PRODUCT_TYPE = '107';

    private const BTS_PRICE_SURCHARGE = 5000;

    /** @var array<int, int> */
    private const BTS_SELECTABLE_PRODUCT_IDS = [1, 2, 3, 4, 13];

    public int $b1g1FreeProductId = 1;

    public int $btsProductId = 1;

    public function mount()
    {
        // Produk promo B1G1 dan BTS selalu ditampilkan lebih dulu.
        $this->products = Product::whereNot("type", "addon")
            ->where('status', 'active')
            ->get()
            ->sortByDesc(fn ($p) => in_array($p->type, ['106', self::BTS_PRODUCT_TYPE], true))
            ->values();
        $this->order = Order::latest()->first();

        // ambil product_id saja supaya ringan
        $this->orderItems = OrderItem::where('order_id', $this->order->id)
            ->pluck('product_id')
            ->toArray();

        $this->checkHolidayActive();
    }

    private function checkHolidayActive(): void
    {
        if (self::HOLIDAY_TEST_MODE) {
            $this->holidayActive = true;
            return;
        }

        $now = Carbon::now();

        // Senin (1) s/d Kamis (4)
        $isValidDay = in_array((int) $now->dayOfWeekIso, [1, 2, 3, 4]);

        // Jam 11:00 - 15:00
        $isValidTime = $now->format('H:i') >= '11:00' && $now->format('H:i') <= '15:00';

        $this->holidayActive = $isValidDay && $isValidTime;
    }

    private function refreshOrderItems()
{
    $this->orderItems = OrderItem::where('order_id', $this->order->id)
        ->pluck('product_id')
        ->toArray();
}
    // Jumlah lembar standar per produk (config services.booth.default_prints): BigRoom = 2.
    private function basePrints(int $productId): int
    {
        return max(1, (int) (config('services.booth.default_prints', [])[$productId] ?? 1));
    }

    // Bikin baris order_item buat 1 unit produk. B1G1 jadi 2 baris sekaligus.
    private function createProductLines(int $productId): void
    {
        if ($productId === self::B1G1_PRODUCT) {
            // Baris High Angle (dibayar)
            OrderItem::create([
                'order_id'   => $this->order->id,
                'product_id' => $productId,
                'printType'  => self::B1G1_HIGHANGLE_PRINT_TYPE,
                'printCount' => 1,
            ]);

            // Baris produk gratis sesuai pilihan dropdown
            $freeProduct = $this->selectedB1G1FreeProduct();

            OrderItem::create([
                'order_id'   => $this->order->id,
                'product_id' => $productId,
                'printType'  => (int) $freeProduct->type,
                'printCount' => $this->basePrints((int) $freeProduct->id),
            ]);

            return;
        }

        if ($this->isBtsProduct($productId)) {
            $selectedProduct = $this->selectedBtsProduct();

            if (! $selectedProduct) {
                throw ValidationException::withMessages([
                    'btsProductId' => 'Pilih produk BTS yang valid.',
                ]);
            }

            OrderItem::create([
                'order_id'   => $this->order->id,
                'product_id' => $productId,
                'printType'  => $selectedProduct->type,
                'printCount' => $this->basePrints((int) $selectedProduct->id),
            ]);

            return;
        }

        $type = $this->products->where('id', $productId)->first()->type;

        OrderItem::create([
            'order_id'   => $this->order->id,
            'product_id' => $productId,
            'printType'  => $type,
            'printCount' => $this->basePrints($productId),
        ]);
    }

    // Hapus 1 unit produk. B1G1 kehapus sepasang (2 baris) sekaligus.
    private function removeProductUnit(int $productId): void
    {
        $perUnit = $productId === self::B1G1_PRODUCT ? self::B1G1_LINES_PER_UNIT : 1;

        $ids = OrderItem::where('order_id', $this->order->id)
            ->where('product_id', $productId)
            ->orderByDesc('id')
            ->limit($perUnit)
            ->pluck('id');

        OrderItem::whereIn('id', $ids)->delete();
    }

    /**
     * Pilihan produk gratis B1G1 (Standar 2 Lembar / 4 Foto / 6 Foto) buat dropdown.
     */
    public function b1g1FreeProducts()
    {
        return $this->products->whereIn('id', self::B1G1_FREE_PRODUCT_IDS)->values();
    }

    public function btsSelectableProducts(): EloquentCollection
    {
        return $this->products->whereIn('id', self::BTS_SELECTABLE_PRODUCT_IDS)->values();
    }

    public function btsPriceForSelectedProduct(): ?float
    {
        $selectedProduct = $this->selectedBtsProduct();

        return $selectedProduct
            ? (float) $selectedProduct->price + self::BTS_PRICE_SURCHARGE
            : null;
    }

    /**
     * @return array<string, int>
     */
    public function btsProductSummary(int $productId): array
    {
        $productNamesByType = $this->btsSelectableProducts()->mapWithKeys(
            fn ($product) => [(string) $product->type => $product->name]
        );

        return OrderItem::where('order_id', $this->order->id)
            ->where('product_id', $productId)
            ->orderBy('id')
            ->pluck('printType')
            ->map(fn ($printType) => $productNamesByType[(string) $printType] ?? 'Produk pilihan')
            ->countBy()
            ->all();
    }

    private function isBtsProduct(int $productId): bool
    {
        return $this->products->firstWhere('id', $productId)?->type === self::BTS_PRODUCT_TYPE;
    }

    private function selectedBtsProduct(): ?Product
    {
        $btsProduct = $this->products->firstWhere('type', self::BTS_PRODUCT_TYPE);
        $lockedPrintType = $btsProduct
            ? OrderItem::where('order_id', $this->order->id)
                ->where('product_id', $btsProduct->id)
                ->latest('id')
                ->value('printType')
            : null;

        if ($lockedPrintType !== null) {
            $lockedProduct = $this->btsSelectableProducts()->firstWhere('type', (string) $lockedPrintType);

            if ($lockedProduct) {
                return $lockedProduct;
            }
        }

        if (! in_array($this->btsProductId, self::BTS_SELECTABLE_PRODUCT_IDS, true)) {
            return null;
        }

        return $this->btsSelectableProducts()->firstWhere('id', $this->btsProductId);
    }

    /**
     * Produk gratis yang lagi kepilih di dropdown. Value aneh → fallback Standar 2 Lembar.
     */
    private function selectedB1G1FreeProduct(): Product
    {
        $lockedPrintType = OrderItem::where('order_id', $this->order->id)
            ->where('product_id', self::B1G1_PRODUCT)
            ->where('printType', '!=', self::B1G1_HIGHANGLE_PRINT_TYPE)
            ->latest('id')
            ->value('printType');

        if ($lockedPrintType !== null) {
            $lockedProduct = $this->b1g1FreeProducts()->firstWhere('type', (string) $lockedPrintType);

            if ($lockedProduct) {
                return $lockedProduct;
            }
        }

        $freeProductId = in_array($this->b1g1FreeProductId, self::B1G1_FREE_PRODUCT_IDS, true)
            ? $this->b1g1FreeProductId
            : self::B1G1_FREE_PRODUCT_IDS[0];

        return $this->products->firstWhere('id', $freeProductId)
            ?? Product::findOrFail($freeProductId);
    }

    /**
     * Ringkasan produk gratis B1G1 yang udah masuk cart, mis. ['Standar 2 Lembar' => 1].
     *
     * @return array<string, int>
     */
    public function b1g1FreeSummary(): array
    {
        $freeNamesByType = $this->b1g1FreeProducts()->mapWithKeys(
            fn ($product) => [(int) $product->type => $product->name]
        );

        return OrderItem::where('order_id', $this->order->id)
            ->where('product_id', self::B1G1_PRODUCT)
            ->where('printType', '!=', self::B1G1_HIGHANGLE_PRINT_TYPE)
            ->pluck('printType')
            ->map(fn ($printType) => $freeNamesByType[(int) $printType] ?? 'Standar')
            ->countBy()
            ->all();
    }

    public function increaseProduct($productId)
    {
        $this->createProductLines((int) $productId);
        $this->refreshOrderItems();
    }

    public function decreaseProduct($productId)
    {
        $this->removeProductUnit((int) $productId);
        $this->refreshOrderItems();
    }

    public function toggleProduct($productId)
    {
        $productId = (int) $productId;

        if (in_array($productId, $this->orderItems)) {
            // Cancel → hapus semua baris produk ini (semua pasangan untuk B1G1).
            OrderItem::where('order_id', $this->order->id)
                ->where('product_id', $productId)
                ->delete();

            $this->orderItems = array_values(array_diff($this->orderItems, [$productId]));

            return;
        }

        $this->createProductLines($productId);
        $this->refreshOrderItems();
    }

    };
    ?>

<style>
    /* ── Paksa badge selalu tampil, ga usah nunggu hover ── */
    .card__badge {
        opacity: 1 !important;
        visibility: visible !important;
        pointer-events: auto !important;
        /*transform: none !important;*/
        z-index :9999999 !important;
    }

    /* ── Badge promo Holiday: eye catching + fun ── */
    .promo-holiday {
        background: linear-gradient(135deg, #ff5e8e, #ff9a3c) !important;
        border: 2px solid #fff;
        border-radius: 14px;
        padding: 6px 10px;
        box-shadow: 0 4px 14px rgba(255, 94, 142, 0.55);
        animation: promoPulse 1.6s ease-in-out infinite;
        line-height: 1.15;
    }

    .promo-holiday__tag {
        font-size: 0.75rem;
        font-weight: 800;
        letter-spacing: 0.5px;
        color: #fff;
        text-shadow: 0 1px 2px rgba(0,0,0,0.25);
        margin-bottom: 2px;
    }

    .promo-holiday__old {
        font-size: 0.85rem;
        color: #ffe1ea;
        text-decoration: line-through;
        opacity: 0.85;
    }

    .promo-holiday__new {
        font-size: 1.15rem;
        font-weight: 900;
        color: #fff;
    }

    @keyframes promoPulse {
        0%   { transform: scale(1);    box-shadow: 0 4px 14px rgba(74, 144, 217, 0.50); }
        50%  { transform: scale(1.05); box-shadow: 0 6px 20px rgba(74, 144, 217, 0.70); }
        100% { transform: scale(1);    box-shadow: 0 4px 14px rgba(74, 144, 217, 0.50); }
    }

    /* ── Badge promo B1G1 Rainy Days: cool blue/slate ── */
    .promo-b1g1 {
        background: linear-gradient(135deg, #4a90d9, #6c7a8e) !important;
        border: 2px solid #d0e4f7;
        border-radius: 14px;
        padding: 6px 10px;
        box-shadow: 0 4px 14px rgba(74, 144, 217, 0.50);
        animation: promoPulse 1.6s ease-in-out infinite;
        line-height: 1.15;
    }

    .promo-b1g1__tag {
        font-size: 0.72rem;
        font-weight: 800;
        letter-spacing: 0.5px;
        color: #e8f4ff;
        text-shadow: 0 1px 2px rgba(0,0,0,0.30);
        margin-bottom: 2px;
    }

    .promo-b1g1__old {
        font-size: 0.85rem;
        color: #b8d4f0;
        text-decoration: line-through;
        opacity: 0.9;
    }

    .promo-b1g1__new {
        font-size: 1.15rem;
        font-weight: 900;
        color: #fff;
    }
    /* ── Pemanis background: soft pastel blobs. Taro di html (canvas) biar
       nembus ke seluruh halaman — style.css udah set html bg, jadi override. ── */
    html {
        background-color: #eef3f9;
        background-image:
            radial-gradient(50vw 50vw at 10% 5%,  rgba(74, 144, 217, 0.18), transparent 60%),
            radial-gradient(45vw 45vw at 90% 15%, rgba(108, 122, 142, 0.20), transparent 60%),
            radial-gradient(55vw 55vw at 82% 95%, rgba(100, 149, 237, 0.15), transparent 62%),
            radial-gradient(45vw 45vw at 15% 92%, rgba(176, 196, 222, 0.28), transparent 62%);
        background-attachment: fixed;
        background-repeat: no-repeat;
    }

    body {
        background: transparent;
    }

    .cart-sugar-bg {
        background: transparent;
        min-height: 100vh;
    }
</style>

<container class="cart-sugar-bg d-flex flex-column text-center align-item-center justify-content-center " style="background:transparent;">
    @if ($orderItems)
    <div class="d-flex justify-content-end" style="position:sticky;top:0;">
        <a href="/checkout/{{$order->id}}"  class="btn btn-primary mt-4 mx-4 fs-3 rounded-pill px-1 fw-bold border-4 " style="background-color: #4a90d9;border-color: #b0c4de;width:10rem;z-index:100">NEXT <i class="fa-solid text-white fa-right-long"></i></a>
    </div>
    @else
    @endif

    <h1 class="mt-5 mb-2" style="font-weight: bold;">
        Kategori & List Harga
    </h1>
    <h3 class="fw-light mt-3">Temukan berbagai kategori produk lengkap dengan list harga terbaru</h3>


    <div class="container pricelist mt-3 d-flex flex-row" style="height: 45vw;">
            @foreach ($products as $product)
        @php
            $isHolidayProduct = $holidayActive && in_array($product->id, self::HOLIDAY_PRODUCT_IDS);
        @endphp
        <div class="card col-3 h-100 mx-2 rounded-3">
            <div class="card__shine"></div>
                <div class="card__glow"></div>
                <div class="card__content">
            @if(in_array($product->id,$orderItems))

            @php
                $unitCount = collect($orderItems)->filter(fn($id) => $id == $product->id)->count();
                // B1G1 nyimpen 2 baris per unit → tampilin jumlah unit sebenarnya.
                if ((int) $product->id === 14) { $unitCount = intdiv($unitCount, 2); }
            @endphp
            <div class="card__badge selected fs-4 text-white">
                <i class="bi bi-cart-check text-white fw-bold"></i>-{{ $unitCount }}
                @if ($product->type === self::BTS_PRODUCT_TYPE)
                    @if (($btsPrice = $this->btsPriceForSelectedProduct()) !== null)
                        <div class="fs-6">Rp {{ number_format($btsPrice, 0, ',', '.') }}</div>
                    @endif
                @endif
            </div>

            @elseif($isHolidayProduct)
            <div class="card__badge promo-holiday text-white">
                <div class="promo-holiday__tag">PROMO HOLIDAY</div>
                <div class="promo-holiday__old">Rp {{ number_format($product->price,0,',','.') }}</div>
                <div class="promo-holiday__new">Rp {{ number_format(40000,0,',','.') }}</div>
            </div>

            @elseif((int) $product->id === 14)
            @php
                // Harga "normal" = High Angle (4) + produk gratis yang dipilih, dicoret.
                $b1g1Old = (optional($products->firstWhere('id', 4))->price ?? 0)
                         + (optional($products->firstWhere('id', $b1g1FreeProductId))->price ?? 0);
            @endphp
            <div class="card__badge promo-b1g1 text-white">
                <div class="promo-b1g1__tag">{{$product->name}}</div>
                <div class="promo-b1g1__old">Rp {{ number_format($b1g1Old, 0, ',', '.') }}</div>
                <div class="promo-b1g1__new">Rp {{ number_format($product->price, 0, ',', '.') }}</div>
            </div>

            @elseif($product->type === self::BTS_PRODUCT_TYPE)
            <div class="card__badge promo-b1g1 text-white">
                <div class="promo-b1g1__tag">{{ $product->name }}</div>
                @if (($btsPrice = $this->btsPriceForSelectedProduct()) !== null)
                    <div class="promo-b1g1__new">Rp {{ number_format($btsPrice, 0, ',', '.') }}</div>
                @endif
            </div>

            @else
            <div class="card__badge fs-5">
                 Rp {{ number_format($product->price,0,',','.') }}
            </div>
            @endif
                    <div style="--bg-color: #a78bfa;" class="card__image h-75"><img src="assets/img/{{ $product->img }}" style="object-fit: cover; height:80%" alt=""></div>
                    <div class="card__text">
                    <p class="card__title fs-3">{{ $product->name }}</p>
                    <p class="card__description fs-4">{{ $product->description }}</p>
                    </div>
                    <div class="card__footer ">
                    {{-- <div class="card__price dropdown">
                        <div class=" dropdown-toggle" type="button" id="dropdownMenuButton1" data-bs-toggle="dropdown" aria-expanded="false">
                            What I get
                        </div>
                        <ul class="dropdown-menu" aria-labelledby="dropdownMenuButton1">
                            <li><a class="dropdown-item" href="#">Action</a></li>
                            <li><a class="dropdown-item" href="#">Another action</a></li>
                            <li><a class="dropdown-item" href="#">Something else here</a></li>
                        </ul>
                    </div> --}}
                    <div class="container">

                        <div class="row justify-content-between">
                            @if ((int) $product->id === 14)
                                <div class="col-12 mb-2 text-start">
                                    @if (in_array($product->id, $orderItems))
                                        <div class="small mt-1">
                                            Produk gratis terpilih:
                                            @foreach ($this->b1g1FreeSummary() as $freeName => $freeQty)
                                                <span class="badge bg-success">{{ $freeName }} ×{{ $freeQty }}</span>
                                            @endforeach
                                        </div>
                                    @else
                                        <label for="b1g1-free-product" class="fw-bold fs-6 mb-1">🎁 Pilih produk GRATIS</label>
                                        <select id="b1g1-free-product"
                                                wire:model.live="b1g1FreeProductId"
                                                class="form-select fw-bold">
                                            @foreach ($this->b1g1FreeProducts() as $freeProduct)
                                                <option value="{{ $freeProduct->id }}">{{ $freeProduct->name }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                </div>
                            @elseif ($product->type === self::BTS_PRODUCT_TYPE)
                                <div class="col-12 mb-2 text-start">
                                    @if (in_array($product->id, $orderItems))
                                        <div class="small mt-1">
                                            Kode untuk:
                                            @foreach ($this->btsProductSummary($product->id) as $btsProductName => $btsQty)
                                                <span class="badge bg-success">{{ $btsProductName }} ×{{ $btsQty }}</span>
                                            @endforeach
                                        </div>
                                    @else
                                        <!-- <label for="bts-product-{{ $product->id }}" class="fw-bold fs-6 mb-1">Pilih produk untuk dibuatkan kode</label> -->
                                        <select id="bts-product-{{ $product->id }}"
                                                wire:model.live="btsProductId"
                                                class="form-select fw-bold">
                                            @foreach ($this->btsSelectableProducts() as $btsProduct)
                                                <option value="{{ $btsProduct->id }}">{{ $btsProduct->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('btsProductId')
                                            <div class="small text-danger mt-1">{{ $message }}</div>
                                        @enderror
                                    @endif
                                </div>
                            @endif
                            <div class="col-12">

                    <button wire:click="toggleProduct({{ $product->id }})" class="card__button active mb-2 rounded btn fw-bold fs-4 w-100"  style="background-color: #4a90d9; color: #eef3f9;">
                        @if(in_array($product->id,$orderItems))
                        Cancel
                    @else

                        Pilih  <i class="ms-2 bi bi-bag-check-fill" style="color: #fff4f9;"></i>
                    @endif
                    </button>
                            </div>
                                @if(in_array($product->id,$orderItems))
                            <div class="col-6">
                        <button wire:click="decreaseProduct({{ $product->id }})" class="card__button active  rounded btn fw-bold fs-4 w-100"  style="background-color: #4a90d9; color: #eef3f9;">-
                    </button>
                            </div>
                        @else
                    @endif
                        @if(in_array($product->id,$orderItems))
                            <div class="col-6">


                        <button wire:click="increaseProduct({{ $product->id }})" class="card__button active  rounded btn fw-bold fs-4 w-100"  style="background-color: #4a90d9; color: #eef3f9;">+
                    </button>
                            </div>
                        @else
                    @endif
                        </div>
                    </div>
                </div>
                    </div>
        </div>
    @endforeach
</div>

</container>