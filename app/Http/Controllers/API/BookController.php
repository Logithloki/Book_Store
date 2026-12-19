<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Cart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class BookController extends Controller
{
    /**
     * Display a listing of the books.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:120',
            'type' => ['nullable', Rule::in(['Sell', 'Rental', 'Exchange'])],
            'condition' => ['nullable', Rule::in(['New', 'Good', 'Fair', 'Poor', 'Used'])],
            'category' => 'nullable|string|max:100',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => ['nullable', 'numeric', 'min:0', Rule::when($request->filled('min_price'), 'gte:min_price')],
            'sort_by' => ['nullable', Rule::in(['newest', 'price_asc', 'price_desc'])],
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|between:1,50',
        ]);

        $query = Book::query();
        foreach (['type', 'condition', 'category'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['min_price'])) {
            $query->where('price', '>=', (float) $filters['min_price']);
        }
        if (isset($filters['max_price'])) {
            $query->where('price', '<=', (float) $filters['max_price']);
        }

        if (isset($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('author', 'like', "%{$search}%");
            });
        }

        match ($filters['sort_by'] ?? 'newest') {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            default => $query->latest(),
        };

        return response()->json($query->orderBy('_id')->paginate((int) ($filters['per_page'] ?? 10)));
    }

    /**
     * Display the specified book.
     *
     * @param  string  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        $book = Book::findOrFail($id);
        
        // Load related books
        $relatedBooks = Book::where('category', $book->category)
            ->where('_id', '!=', $book->_id)
            ->take(5)
            ->get();
            
        return response()->json([
            'book' => $book,
            'related_books' => $relatedBooks
        ]);
    }
    
    /**
     * Get the latest books.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function latest()
    {
        $latestBooks = Book::latest()->take(10)->get();
        
        return response()->json($latestBooks);
    }
    
    /**
     * Get books for exchange.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function exchange()
    {
        $exchangeBooks = Book::where('type', 'Exchange')->take(10)->get();
        
        return response()->json($exchangeBooks);
    }
    
    /**
     * Get used books.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function used()
    {
        $usedBooks = Book::whereIn('condition', ['Good', 'Fair', 'Poor', 'Used'])->latest()->take(10)->get();
        
        return response()->json($usedBooks);
    }
    
    /**
     * Store a newly created book.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'author' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'type' => 'required|in:Sell,Rental,Exchange',
            'condition' => 'required|in:New,Good,Fair,Poor',
            'price' => 'required_if:type,Sell|numeric|nullable',
            'rental_days' => 'required_if:type,Rental|integer|nullable',
            'exchange_category' => 'required_if:type,Exchange|string|nullable',
            'pages' => 'nullable|integer',
            'year' => 'nullable|integer',
            'language' => 'nullable|string',
            'cover' => 'nullable|string',
            'stock' => 'sometimes|integer|min:0',
            'description' => 'nullable|string'
        ]);
        
        // Get the authenticated user
        $user = $request->user();
        
        // Check if the user has an active subscription
        if (empty($user->payment)) {
            return response()->json([
                'message' => 'You need to subscribe to a plan before uploading books.',
                'redirect' => route('packages')
            ], 403);
        }
        
        // Create the book with the user_id and subscription plan
        $book = Book::create(array_merge(
            $validated,
            [
                'user_id' => $user->id,
                'payment' => $user->payment // Store the subscription plan with the book
            ]
        ));
        
        return response()->json([
            'message' => 'Book created successfully',
            'book' => $book
        ], 201);
    }
    
    /**
     * Update the specified book.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id)
    {
        $book = Book::findOrFail($id);
        
        // Verify ownership
        if ((string) $request->user()->id !== (string) $book->user_id) {
            return response()->json([
                'message' => 'You do not have permission to update this book'
            ], 403);
        }
        
        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'author' => 'sometimes|string|max:255',
            'category' => 'sometimes|string|max:100',
            'type' => 'sometimes|in:Sell,Rental,Exchange',
            'condition' => 'sometimes|in:New,Good,Fair,Poor',
            'price' => 'required_if:type,Sell|numeric|nullable',
            'rental_days' => 'required_if:type,Rental|integer|nullable',
            'exchange_category' => 'required_if:type,Exchange|string|nullable',
            'pages' => 'nullable|integer',
            'year' => 'nullable|integer',
            'language' => 'nullable|string',
            'cover' => 'nullable|string',
            'stock' => 'sometimes|integer|min:0',
            'description' => 'nullable|string'
        ]);
        
        $book->update($validated);
        
        return response()->json([
            'message' => 'Book updated successfully',
            'book' => $book
        ]);
    }

    public function uploadImage(Request $request, string $id)
    {
        $book = Book::findOrFail($id);
        abort_unless((string) $book->user_id === (string) $request->user()->id, 403);

        $request->validate([
            'image' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:max_width=4096,max_height=4096',
        ]);

        $disk = Storage::disk('public');
        $path = $request->file('image')->store('covers', 'public');
        abort_if($path === false, 503, 'Could not store the cover image.');

        try {
            $book->cover = $path;
            $book->image = $path;
            if (! $book->save()) {
                abort(503, 'Could not save the cover image.');
            }
        } catch (\Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        return response()->json(['message' => 'Cover saved.', 'book' => $book]);
    }
    
    /**
     * Remove the specified book.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Request $request, $id)
    {
        $book = Book::findOrFail($id);
        
        // Verify ownership
        if ((string) $request->user()->id !== (string) $book->user_id) {
            return response()->json([
                'message' => 'You do not have permission to delete this book'
            ], 403);
        }
        
        // Check if the book is in any user's cart
        $inCart = Cart::where('book_id', $id)->exists();
        
        if ($inCart) {
            return response()->json([
                'message' => 'Cannot delete book as it is in one or more user carts'
            ], 400);
        }
        
        $book->delete();
        
        return response()->json([
            'message' => 'Book deleted successfully'
        ]);
    }
    
    /**
     * Get books uploaded by the authenticated user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function myBooks(Request $request)
    {
        $books = Book::where('user_id', $request->user()->id)->get();
        
        return response()->json($books);
    }
}
