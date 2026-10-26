<?php

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Workbench\App\Models\Category;
use Workbench\App\Models\Employee;
use Workbench\App\Models\User;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // updateOrCreate: testbench's workbench.user may already have created the account.
        User::query()->updateOrCreate(['email' => 'salman@example.com'], [
            'name' => 'Salman Hijazi',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);

        $this->employees([
            ['Salman Hijazi', 'Chief Executive Officer', 'Leadership', '/avatar.webp', [
                ['Ayesha Malik', 'Chief Technology Officer', 'Engineering', null, [
                    ['Omar Farooq', 'Engineering Manager', 'Engineering', null, [
                        ['Hira Khan', 'Senior Engineer', 'Engineering'],
                        ['Bilal Ahmed', 'Backend Engineer', 'Engineering'],
                        ['Sana Iqbal', 'Frontend Engineer', 'Engineering'],
                    ]],
                    ['Zara Sheikh', 'Head of Product', 'Product', null, [
                        ['Usman Tariq', 'Product Designer', 'Product'],
                        ['Maryam Aslam', 'Product Manager', 'Product'],
                    ]],
                ]],
                ['Daniel Brooks', 'Chief Operating Officer', 'Operations', null, [
                    ['Fatima Noor', 'People Lead', 'People', null, [
                        ['Ali Raza', 'Recruiter', 'People'],
                    ]],
                    ['Emma Clarke', 'Finance Lead', 'Finance', null, [
                        ['Hamza Qureshi', 'Accountant', 'Finance'],
                    ]],
                ]],
                ['Sophie Turner', 'Head of Sales', 'Sales', null, [
                    ['Ahmed Siddiqui', 'Account Executive', 'Sales'],
                    ['Laura Bennett', 'Account Executive', 'Sales'],
                    ['Imran Shah', 'Sales Engineer', 'Sales'],
                ]],
            ]],
        ]);

        $this->categories([['All products', 0, [
            ['Electronics', 0, [
                ['Laptops', 42],
                ['Phones', 58],
                ['Audio', 0, [
                    ['Headphones', 31],
                    ['Speakers', 17],
                ]],
                ['Accessories', 96],
            ]],
            ['Home & Kitchen', 0, [
                ['Cookware', 24],
                ['Appliances', 19],
                ['Furniture', 0, [
                    ['Chairs', 12],
                    ['Desks', 9],
                ]],
            ]],
            ['Outdoors', 0, [
                ['Camping', 27],
                ['Cycling', 14],
            ]],
        ]]]);
    }

    /** @param  array<int, array<int, mixed>>  $people */
    protected function employees(array $people, ?int $managerId = null): void
    {
        foreach ($people as $person) {
            $employee = Employee::query()->create([
                'name' => $person[0],
                'title' => $person[1],
                'department' => $person[2],
                'photo' => $person[3] ?? null,
                'manager_id' => $managerId,
            ]);

            $this->employees($person[4] ?? [], $employee->getKey());
        }
    }

    /** @param  array<int, array<int, mixed>>  $categories */
    protected function categories(array $categories, ?int $parentId = null): void
    {
        foreach ($categories as $category) {
            $record = Category::query()->create([
                'name' => $category[0],
                'products' => $category[1],
                'parent_id' => $parentId,
            ]);

            $this->categories($category[2] ?? [], $record->getKey());
        }
    }
}
