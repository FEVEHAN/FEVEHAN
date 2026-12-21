<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Product\AskQuestion;
use App\Http\Requests\Shop\ProductQuestionRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * A question about a product (route product-question.store): kept as
 * pending, published under “Soru ve Cevap” with the shop's answer once
 * the team has answered it in the panel; the answer also goes to the
 * e-mail address given. 303 back to the product's questions with what
 * happens next; JSON for a script.
 */
class ProductQuestionController
{
    public function store(ProductQuestionRequest $request, AskQuestion $ask): JsonResponse|RedirectResponse
    {
        $user = $request->user() instanceof User ? $request->user() : null;
        $product = $request->product();

        $question = $ask($product, (string) $request->validated('question'), $request->validated('name'), $request->validated('email'), $user);
        $message = __('Sorunuz bize ulaştı. Yanıtımızı e-postayla göndereceğiz; yanıtlanan sorular bu sayfada da yayınlanır.');

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'id' => $question->getKey()], 201);
        }

        return redirect()->to($product->url.'#qa-title', 303)->with('status', $message);
    }
}
