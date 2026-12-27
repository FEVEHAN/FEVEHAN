<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A T.C. kimlik no. is kept encrypted (decision 0167): in the address book,
 * and on the order in a column of its own. The address snapshots of orders
 * and pickup requests no longer carry it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->text('national_id')->nullable()->change();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->text('national_id')->nullable()->after('billing_address');
        });

        DB::table('addresses')->select(['id', 'national_id'])->whereNotNull('national_id')->eachById(function (object $address): void {
            DB::table('addresses')->where('id', $address->id)->update(['national_id' => Crypt::encryptString($address->national_id)]);
        });

        DB::table('orders')
            ->select(['id', 'shipping_address', 'billing_address'])
            ->where(fn ($query) => $query->where('shipping_address', 'like', '%"national_id"%')->orWhere('billing_address', 'like', '%"national_id"%'))
            ->eachById(function (object $order): void {
                $shipping = json_decode((string) $order->shipping_address, true);
                $billing = json_decode((string) $order->billing_address, true);
                $number = $billing['national_id'] ?? null;
                unset($shipping['national_id'], $billing['national_id']);

                DB::table('orders')->where('id', $order->id)->update([
                    'national_id' => filled($number) ? Crypt::encryptString((string) $number) : null,
                    'shipping_address' => is_array($shipping) ? json_encode($shipping, JSON_THROW_ON_ERROR) : $order->shipping_address,
                    'billing_address' => is_array($billing) ? json_encode($billing, JSON_THROW_ON_ERROR) : $order->billing_address,
                ]);
            });

        DB::table('form_submissions')->select(['id', 'data'])->where('data', 'like', '%"national_id"%')->eachById(function (object $submission): void {
            $data = (array) json_decode((string) $submission->data, true);
            unset($data['address']['national_id']);

            DB::table('form_submissions')->where('id', $submission->id)->update(['data' => json_encode($data, JSON_THROW_ON_ERROR)]);
        });
    }

    public function down(): void
    {
        DB::table('orders')->select(['id', 'billing_address', 'national_id'])->whereNotNull('national_id')->eachById(function (object $order): void {
            $billing = ['national_id' => Crypt::decryptString($order->national_id)] + (array) json_decode((string) $order->billing_address, true);

            DB::table('orders')->where('id', $order->id)->update(['billing_address' => json_encode($billing, JSON_THROW_ON_ERROR)]);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('national_id');
        });

        DB::table('addresses')->select(['id', 'national_id'])->whereNotNull('national_id')->eachById(function (object $address): void {
            DB::table('addresses')->where('id', $address->id)->update(['national_id' => Crypt::decryptString($address->national_id)]);
        });

        Schema::table('addresses', function (Blueprint $table) {
            $table->string('national_id', 11)->nullable()->change();
        });
    }
};
