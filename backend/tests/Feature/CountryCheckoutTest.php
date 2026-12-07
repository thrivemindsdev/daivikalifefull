<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Vendor;
use App\Models\VendorStock;
use App\Services\Countries;
use App\Services\Reports;
use App\Services\VendorRouting;
use App\Support\Text;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CountryCheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Guarantee we are strictly on in-memory SQLite during tests
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        $pdo = DB::connection('sqlite')->getPdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS "Product" (
            "id" TEXT PRIMARY KEY,
            "name" TEXT NOT NULL,
            "code" TEXT NOT NULL DEFAULT "",
            "price" REAL NOT NULL DEFAULT 0,
            "mrp" REAL NOT NULL DEFAULT 0,
            "category" TEXT NOT NULL DEFAULT "",
            "gender" TEXT NOT NULL DEFAULT "",
            "image" TEXT NOT NULL DEFAULT "",
            "images" TEXT DEFAULT "[]",
            "variants" TEXT DEFAULT "[]",
            "inventory" TEXT DEFAULT "[]",
            "gstRate" REAL,
            "hsnCode" TEXT DEFAULT "",
            "createdAt" TEXT,
            "updatedAt" TEXT
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS "ProductGroup" (
            "id" TEXT PRIMARY KEY,
            "name" TEXT NOT NULL,
            "productIds" TEXT DEFAULT "[]",
            "createdAt" TEXT,
            "updatedAt" TEXT
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS "Setting" (
            "id" TEXT PRIMARY KEY,
            "key" TEXT UNIQUE NOT NULL,
            "value" TEXT NOT NULL,
            "createdAt" TEXT,
            "updatedAt" TEXT
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS "Vendor" (
            "id" TEXT PRIMARY KEY,
            "name" TEXT NOT NULL,
            "businessName" TEXT NOT NULL DEFAULT "",
            "phone" TEXT NOT NULL DEFAULT "",
            "email" TEXT NOT NULL DEFAULT "",
            "address" TEXT NOT NULL DEFAULT "",
            "state" TEXT NOT NULL DEFAULT "",
            "district" TEXT NOT NULL DEFAULT "",
            "pincode" TEXT NOT NULL DEFAULT "",
            "isActive" INTEGER NOT NULL DEFAULT 1,
            "createdAt" TEXT,
            "updatedAt" TEXT
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS "VendorStock" (
            "id" TEXT PRIMARY KEY,
            "vendorId" TEXT NOT NULL,
            "productId" TEXT NOT NULL,
            "variant" TEXT NOT NULL DEFAULT "",
            "color" TEXT NOT NULL DEFAULT "",
            "stock" INTEGER NOT NULL DEFAULT 0,
            "isActive" INTEGER NOT NULL DEFAULT 1,
            "createdAt" TEXT,
            "updatedAt" TEXT
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS "Order" (
            "id" TEXT PRIMARY KEY,
            "razorpay_payment_id" TEXT NOT NULL DEFAULT "",
            "invoiceNumber" TEXT NOT NULL DEFAULT "",
            "orderNumber" TEXT NOT NULL DEFAULT "",
            "user" TEXT NOT NULL DEFAULT "",
            "email" TEXT NOT NULL DEFAULT "",
            "phone" TEXT NOT NULL DEFAULT "",
            "total" REAL NOT NULL DEFAULT 0,
            "shippingCharge" REAL NOT NULL DEFAULT 0,
            "status" TEXT NOT NULL DEFAULT "Pending Payment",
            "paymentStatus" TEXT NOT NULL DEFAULT "Pending",
            "paymentMethod" TEXT NOT NULL DEFAULT "Razorpay",
            "isPartialCod" INTEGER NOT NULL DEFAULT 0,
            "advanceAmount" REAL NOT NULL DEFAULT 0,
            "remainingAmount" REAL NOT NULL DEFAULT 0,
            "codPercent" REAL NOT NULL DEFAULT 30,
            "time" TEXT NOT NULL DEFAULT "",
            "date" TEXT NOT NULL DEFAULT "",
            "address" TEXT DEFAULT "{}",
            "itemsList" TEXT DEFAULT "[]",
            "isGuest" INTEGER NOT NULL DEFAULT 1,
            "userId" TEXT,
            "isStockDecremented" INTEGER NOT NULL DEFAULT 0,
            "discount" REAL NOT NULL DEFAULT 0,
            "couponCode" TEXT NOT NULL DEFAULT "",
            "companyDetails" TEXT DEFAULT "{}",
            "vendorId" TEXT,
            "vendorName" TEXT NOT NULL DEFAULT "",
            "vendorStatus" TEXT NOT NULL DEFAULT "",
            "stockSource" TEXT NOT NULL DEFAULT "",
            "routingLog" TEXT DEFAULT "[]",
            "createdAt" TEXT,
            "updatedAt" TEXT
        )');
        $pdo->exec('CREATE TABLE IF NOT EXISTS "User" (
            "id" TEXT PRIMARY KEY,
            "name" TEXT NOT NULL DEFAULT "",
            "email" TEXT NOT NULL DEFAULT "",
            "phone" TEXT NOT NULL DEFAULT "",
            "role" TEXT NOT NULL DEFAULT "user",
            "createdAt" TEXT,
            "updatedAt" TEXT
        )');

        Product::query()->create([
            'id' => 'prod_test_1',
            'name' => 'Karungali Mala',
            'code' => 'KM01',
            'price' => 450,
            'mrp' => 600,
            'category' => 'Malas',
            'gender' => 'Spiritual',
            'inventory' => [['variant' => '', 'color' => '', 'stock' => 25]],
            'gstRate' => 3,
            'hsnCode' => '7117',
        ]);
    }

    public function test_countries_and_phone_helpers(): void
    {
        $this->assertTrue(Countries::isIndia(null));
        $this->assertTrue(Countries::isIndia(''));
        $this->assertTrue(Countries::isIndia('India'));
        $this->assertTrue(Countries::isIndia('india'));
        $this->assertTrue(Countries::isIndia('IN'));
        $this->assertFalse(Countries::isIndia('United Arab Emirates'));

        $this->assertSame('India', Countries::normalize(null));
        $this->assertSame('India', Countries::normalize('  india '));
        $this->assertSame('United States', Countries::normalize(' United States '));

        $this->assertSame('971501234567', Text::internationalPhone('+971 50 123 4567'));
        $this->assertSame('12345678', Text::internationalPhone('1234-5678'));
        $this->assertNull(Text::internationalPhone('12345'));
    }

    public function test_domestic_india_order_and_legacy_missing_country_remain_unchanged(): void
    {
        // Omitted country (legacy client behavior) -> defaults to India, Kerala shipping = 75, COD allowed
        $res = $this->postJson('/api/orders', [
            'user' => 'Ananthu Minds',
            'email' => 'ananthu@example.com',
            'phone' => '9876543210',
            'isPartialCod' => true,
            'address' => [
                'street' => 'Kakkanad',
                'city' => 'Kochi',
                'district' => 'Ernakulam',
                'state' => 'Kerala',
                'pincode' => '682042',
            ],
            'itemsList' => [
                ['productId' => 'prod_test_1', 'qty' => 1],
            ],
        ]);

        $res->assertStatus(201);
        $data = $res->json('data');
        $this->assertSame('India', $data['address']['country']);
        $this->assertEquals(75, $data['shippingCharge']);
        $this->assertEquals(525, $data['total']);
        $this->assertTrue($data['isPartialCod']);

        // Invalid 5-digit PIN for India is still rejected
        $badPin = $this->postJson('/api/orders', [
            'user' => 'Ananthu Minds',
            'phone' => '9876543210',
            'address' => [
                'street' => 'Kakkanad',
                'city' => 'Kochi',
                'district' => 'Ernakulam',
                'state' => 'Kerala',
                'pincode' => '6820',
                'country' => 'India',
            ],
            'itemsList' => [['productId' => 'prod_test_1', 'qty' => 1]],
        ]);
        $badPin->assertStatus(400);
    }

    public function test_international_order_shipping_zones_validation_and_no_cod(): void
    {
        // 1. Default international rate (1500) even when subtotal >= domestic 600 threshold
        $res = $this->postJson('/api/orders', [
            'user' => 'Aisha Al Mansoori',
            'email' => 'aisha@example.com',
            'phone' => '+971 50 123 4567',
            'isPartialCod' => false,
            'address' => [
                'street' => 'Downtown Boulevard',
                'city' => 'Dubai',
                'district' => '',
                'state' => '',
                'pincode' => '',
                'country' => 'United Arab Emirates',
            ],
            'itemsList' => [
                ['productId' => 'prod_test_1', 'qty' => 2], // 900 > domestic 600 threshold
            ],
        ]);

        $res->assertStatus(201);
        $data = $res->json('data');
        $this->assertSame('United Arab Emirates', $data['address']['country']);
        $this->assertEquals(1500, $data['shippingCharge']);
        $this->assertEquals(2400, $data['total']);

        // 2. COD rejected for non-India country
        $codRes = $this->postJson('/api/orders', [
            'user' => 'John Doe',
            'phone' => '+1 415 555 0199',
            'isPartialCod' => true,
            'address' => [
                'street' => '500 Market St',
                'city' => 'San Francisco',
                'state' => 'California',
                'pincode' => '94105',
                'country' => 'United States',
            ],
            'itemsList' => [['productId' => 'prod_test_1', 'qty' => 1]],
        ]);
        $codRes->assertStatus(400);

        // 3. Admin-configured international zone + Rest of World + intl free shipping threshold
        Setting::query()->create([
            'id' => 'set_zones',
            'key' => 'shipping_zones',
            'value' => [
                ['id' => 'zone_1', 'name' => 'South India', 'rate' => 75, 'states' => ['Kerala'], 'countries' => [], 'rules' => []],
                ['id' => 'zone_uae', 'name' => 'GCC Express', 'rate' => 900, 'states' => [], 'countries' => ['United Arab Emirates'], 'rules' => [['collection' => 'all', 'category' => 'Malas', 'rate' => 50]]],
                ['id' => 'zone_row', 'name' => 'Rest of World', 'rate' => 2200, 'states' => [], 'countries' => ['Rest of World'], 'rules' => []],
            ],
        ]);
        Setting::query()->create([
            'id' => 'set_intl_thresh',
            'key' => 'international_free_shipping_threshold',
            'value' => 5000,
        ]);

        // Exact UAE zone: 900 + 2 * 50 = 1000
        $uaeRes = $this->postJson('/api/orders', [
            'user' => 'Aisha',
            'phone' => '501234567',
            'address' => [
                'street' => 'Al Barsha',
                'city' => 'Dubai',
                'state' => 'Dubai',
                'pincode' => '00000',
                'country' => 'United Arab Emirates',
            ],
            'itemsList' => [['productId' => 'prod_test_1', 'qty' => 2]],
        ]);
        $uaeRes->assertStatus(201);
        $this->assertEquals(1000, $uaeRes->json('data.shippingCharge'));

        // Rest of World zone: 2200
        $ukRes = $this->postJson('/api/orders', [
            'user' => 'Emma',
            'phone' => '+44 20 7946 0958',
            'address' => [
                'street' => '10 Downing St',
                'city' => 'London',
                'state' => 'Greater London',
                'pincode' => 'SW1A 2AA',
                'country' => 'United Kingdom',
            ],
            'itemsList' => [['productId' => 'prod_test_1', 'qty' => 1]],
        ]);
        $ukRes->assertStatus(201);
        $this->assertEquals(2200, $ukRes->json('data.shippingCharge'));

        // International free shipping threshold (5000) reached with qty 12 (5400)
        $freeRes = $this->postJson('/api/orders', [
            'user' => 'Emma',
            'phone' => '+44 20 7946 0958',
            'address' => [
                'street' => '10 Downing St',
                'city' => 'London',
                'state' => 'Greater London',
                'pincode' => 'SW1A 2AA',
                'country' => 'United Kingdom',
            ],
            'itemsList' => [['productId' => 'prod_test_1', 'qty' => 12]],
        ]);
        $freeRes->assertStatus(201);
        $this->assertEquals(0, $freeRes->json('data.shippingCharge'));
    }

    public function test_vendor_routing_tracking_and_reports_handle_countries_safely(): void
    {
        Vendor::query()->create([
            'id' => 'vend_1',
            'name' => 'Kochi Vendor',
            'businessName' => 'Kochi Store',
            'state' => 'Kerala',
            'district' => 'Ernakulam',
            'isActive' => 1,
        ]);
        VendorStock::query()->create([
            'id' => 'vs_1',
            'vendorId' => 'vend_1',
            'productId' => 'prod_test_1',
            'variant' => '',
            'color' => '',
            'stock' => 20,
            'isActive' => 1,
        ]);

        // International order should route to MAIN_STORE, not Kochi vendor
        $routedIntl = VendorRouting::route([
            'address' => ['street' => 'Downtown', 'city' => 'Dubai', 'state' => 'Dubai', 'country' => 'United Arab Emirates'],
            'itemsList' => [['productId' => 'prod_test_1', 'qty' => 1]],
            'routingLog' => [],
        ]);
        $this->assertSame(VendorRouting::MAIN_STORE, $routedIntl['vendorStatus']);
        $this->assertNull($routedIntl['vendorId']);

        // Indian order still routes to Kochi vendor
        $routedIn = VendorRouting::route([
            'address' => ['street' => 'Kakkanad', 'city' => 'Kochi', 'district' => 'Ernakulam', 'state' => 'Kerala', 'country' => 'India'],
            'itemsList' => [['productId' => 'prod_test_1', 'qty' => 1]],
            'routingLog' => [],
        ]);
        $this->assertSame('Assigned', $routedIn['vendorStatus']);
        $this->assertSame('vend_1', $routedIn['vendorId']);

        // Confirmed legacy order (missing country) + confirmed international order (8-digit phone)
        $nowMs = (int) floor(microtime(true) * 1000);
        Order::query()->create([
            'id' => 'ORD_LEGACY_1',
            'orderNumber' => 'DVK000001',
            'invoiceNumber' => 'SPO000001',
            'user' => 'Legacy Indian Customer',
            'phone' => '9876543210',
            'total' => 525,
            'shippingCharge' => 75,
            'status' => 'Delivered',
            'paymentStatus' => 'Paid',
            'paymentMethod' => 'Razorpay',
            'address' => ['street' => 'MG Road', 'city' => 'Kochi', 'state' => 'Kerala', 'pincode' => '682016'],
            'itemsList' => [['productId' => 'prod_test_1', 'name' => 'Karungali Mala', 'qty' => 1, 'price' => 450]],
            'createdAt' => gmdate('Y-m-d H:i:s'),
        ]);
        Order::query()->create([
            'id' => 'ORD_SG_1',
            'orderNumber' => 'DVK000002',
            'invoiceNumber' => 'SPO000002',
            'user' => 'Mei Lin',
            'phone' => '+65 9123 4567',
            'total' => 1950,
            'shippingCharge' => 1500,
            'status' => 'Processing',
            'paymentStatus' => 'Paid',
            'paymentMethod' => 'Razorpay',
            'address' => ['street' => 'Orchard Rd', 'city' => 'Singapore', 'state' => '', 'pincode' => '238801', 'country' => 'Singapore'],
            'itemsList' => [['productId' => 'prod_test_1', 'name' => 'Karungali Mala', 'qty' => 1, 'price' => 450]],
            'createdAt' => gmdate('Y-m-d H:i:s'),
        ]);

        // Tracking works for both 8-digit Singapore number and 10-digit Indian number
        $this->getJson('/api/orders/track?ref=DVK000002&phone=91234567')->assertStatus(200);
        $this->getJson('/api/orders/track?ref=DVK000001&phone=9876543210')->assertStatus(200);

        // Reports include byCountry & country per order (legacy defaults to India)
        $report = Reports::build($nowMs - 86400000, $nowMs + 86400000, 'day');
        $countries = array_column($report['byCountry'], 'key');
        $this->assertContains('India', $countries);
        $this->assertContains('Singapore', $countries);
    }
}
