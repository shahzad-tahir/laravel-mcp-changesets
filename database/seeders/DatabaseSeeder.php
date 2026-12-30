<?php

namespace Database\Seeders;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Invented sample data. Both users have the password "password", so never seed a public server. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->create(['name' => 'Olive Operator', 'email' => 'operator@example.com']);
        User::factory()->reviewer()->create(['name' => 'Remy Reviewer', 'email' => 'reviewer@example.com']);

        $paper = Supplier::create(['code' => 'NORTH-PAPER', 'name' => 'Northwind Paper', 'contact_email' => 'orders@paper.example', 'lead_time_days' => 21, 'min_order_value' => '250.00']);
        $desk = Supplier::create(['code' => 'DESK-CO', 'name' => 'Desk & Co', 'contact_email' => 'sales@desk.example', 'lead_time_days' => 7, 'min_order_value' => '99.50']);

        $paper->products()->createMany([
            ['sku' => 'NOTE-A5', 'name' => 'Dotted notebook A5', 'price_cents' => 1290, 'stock' => 14, 'reorder_point' => 40],
            ['sku' => 'NOTE-A4', 'name' => 'Dotted notebook A4', 'price_cents' => 1690, 'stock' => 85, 'reorder_point' => 40],
            ['sku' => 'CARD-KRAFT', 'name' => 'Kraft index cards', 'price_cents' => 490, 'stock' => 9, 'reorder_point' => 15],
        ]);

        $desk->products()->createMany([
            ['sku' => 'LAMP-CLAMP', 'name' => 'Clamp desk lamp', 'price_cents' => 4900, 'stock' => 22, 'reorder_point' => 10],
            ['sku' => 'TRAY-OAK', 'name' => 'Oak desk tray', 'price_cents' => 3450, 'stock' => 3, 'reorder_point' => 8],
            ['sku' => 'STAND-ALU', 'name' => 'Aluminium laptop stand', 'price_cents' => 5900, 'stock' => 0, 'reorder_point' => 0, 'is_active' => false],
        ]);
    }
}
