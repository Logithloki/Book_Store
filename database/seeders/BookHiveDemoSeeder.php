<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class BookHiveDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (config('database.connections.mongodb.database') !== 'bookhive_demo') {
            throw new RuntimeException('The demo catalog requires its dedicated database.');
        }

        $books = json_decode(
            file_get_contents(__DIR__.'/data/bookhive_demo.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $sellers = [];
        foreach (['Colombo', 'Kandy', 'Galle', 'Negombo', 'Jaffna'] as $index => $city) {
            $sellers[] = User::firstOrCreate(
                ['email' => 'demonstration-seller-'.($index + 1).'@bookhive.example.test'],
                [
                    'name' => $city.' Demo Books',
                    'location' => $city,
                    'password' => Str::random(48),
                ],
            )->id;
        }

        foreach ($books as $index => [$key, $title, $author, $category, $description, $pages, $year]) {
            if (Book::query()->where('demo_key', $key)->exists()) {
                continue;
            }

            $type = ['Sell', 'Exchange', 'Rental'][$index % 3];
            $book = new Book([
                'title' => $title,
                'author' => $author,
                'category' => $category,
                'description' => $description,
                'pages' => $pages,
                'year' => $year,
                'language' => 'English',
                'cover' => rtrim(config('app.url'), '/')."/demo/covers/{$key}.jpg",
                'type' => $type,
                'condition' => ['Good', 'New', 'Fair', 'Good'][$index % 4],
                'price' => match ($type) {
                    'Rental' => 300 + $index * 20,
                    'Sell' => 650 + $index * 70,
                    default => 0,
                },
                'rental_days' => $type === 'Rental' ? 14 : 0,
                'exchange_category' => $type === 'Exchange' ? 'Fiction' : null,
                'stock' => 1,
                'user_id' => $sellers[$index % count($sellers)],
            ]);
            $book->demo_key = $key;
            $book->created_at = now()->subMinutes($index);
            $book->save();
        }
    }
}
