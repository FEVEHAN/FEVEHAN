<?php

namespace App\Domain\Product;

use App\Enums\ReviewStatus;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\User;

/**
 * A question about a product (“Soru Sor”): kept as pending and published
 * on the product page with the shop's answer once the team has answered
 * it (moderation in the panel). The contact form's product topic sends
 * its questions here too.
 */
class AskQuestion
{
    public function __invoke(Product $product, string $question, ?string $name, ?string $email, ?User $user): ProductQuestion
    {
        return ProductQuestion::query()->create([
            'product_id' => $product->getKey(),
            'user_id' => $user?->getKey(),
            'author_name' => filled($name) ? trim((string) $name) : $user?->short_name,
            'email' => filled($email) ? mb_strtolower(trim((string) $email)) : $user?->email,
            'locale' => app()->getLocale(),
            'question' => trim($question),
            'status' => ReviewStatus::Pending,
        ]);
    }
}
