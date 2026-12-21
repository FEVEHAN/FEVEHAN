<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The bank accounts leave the "payment" setting for "banks"
 * (Ayarlar › Şirket Bilgileri).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('payment', function (array $payment): void {
            if (! array_key_exists('banks', $payment)) {
                return;
            }

            $banks = $payment['banks'];
            unset($payment['banks']);

            $this->write('payment', $payment);
            $this->write('banks', $banks);
        });
    }

    public function down(): void
    {
        $this->move('banks', function (array $banks): void {
            $payment = json_decode((string) DB::table('settings')->where('key', 'payment')->value('value'), true);

            if (is_array($payment)) {
                $this->write('payment', [...$payment, 'banks' => $banks]);
                DB::table('settings')->where('key', 'banks')->delete();
            }
        });
    }

    /** @param  Closure(array<array-key, mixed>): void  $change */
    private function move(string $key, Closure $change): void
    {
        $value = json_decode((string) DB::table('settings')->where('key', $key)->value('value'), true);

        if (is_array($value)) {
            $change($value);
        }
    }

    /** @param  array<array-key, mixed>  $value */
    private function write(string $key, array $value): void
    {
        if ($value === []) {
            return;
        }

        $now = now();
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            fn (bool $exists): array => ['value' => json_encode($value, JSON_UNESCAPED_UNICODE), 'updated_at' => $now, ...($exists ? [] : ['created_at' => $now])],
        );
    }
};
