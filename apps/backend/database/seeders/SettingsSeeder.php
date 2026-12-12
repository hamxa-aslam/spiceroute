<?php

namespace Database\Seeders;

use App\Models\BusinessSetting;
use App\Models\DocumentSequence;
use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'business.name', 'value' => 'Spice Route', 'group' => 'identity'],
            ['key' => 'business.currency', 'value' => 'PKR', 'group' => 'financial'],
            ['key' => 'business.timezone', 'value' => 'Asia/Karachi', 'group' => 'identity'],
        ];

        foreach ($settings as $setting) {
            BusinessSetting::query()->updateOrCreate(
                ['key' => $setting['key']],
                ['value' => $setting['value'], 'group' => $setting['group']]
            );
        }

        $sequences = [
            ['document_type' => 'invoice', 'prefix' => 'INV-', 'next_number' => 1, 'padding' => 6, 'reset_policy' => 'never'],
            ['document_type' => 'purchase', 'prefix' => 'PUR-', 'next_number' => 1, 'padding' => 6, 'reset_policy' => 'never'],
            ['document_type' => 'payment', 'prefix' => 'PAY-', 'next_number' => 1, 'padding' => 6, 'reset_policy' => 'never'],
            ['document_type' => 'receipt', 'prefix' => 'RCT-', 'next_number' => 1, 'padding' => 6, 'reset_policy' => 'never'],
            ['document_type' => 'journal', 'prefix' => 'JRN-', 'next_number' => 1, 'padding' => 6, 'reset_policy' => 'never'],
        ];

        foreach ($sequences as $sequence) {
            DocumentSequence::query()->updateOrCreate(
                ['document_type' => $sequence['document_type']],
                $sequence
            );
        }

        $methods = ['Cash', 'Bank Transfer', 'Easypaisa', 'JazzCash', 'Other'];
        foreach ($methods as $index => $name) {
            PaymentMethod::query()->updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'sort_order' => $index, 'is_active' => true]
            );
        }
    }
}
