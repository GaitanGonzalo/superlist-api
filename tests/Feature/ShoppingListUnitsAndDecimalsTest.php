<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ShoppingListUnitsAndDecimalsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function authHeadersFor(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . JWTAuth::fromUser($user),
            'Accept' => 'application/json',
        ];
    }

    public function test_shopping_list_persists_decimal_quantities_and_units_with_default_u(): void
    {
        $user = User::firstOrFail();
        $headers = $this->authHeadersFor($user);

        $createRes = $this->withHeaders($headers)->postJson('/api/lists', [
            'store_name' => 'CARNICERIA CENTRAL',
            'product_list' => [
                [
                    'name' => 'JAMON COCIDO',
                    'quantity' => 250,
                    'unit' => 'g',
                    'price' => 10000,
                ],
                [
                    'name' => 'ASADO',
                    'quantity' => 1.5,
                    'unit' => 'kg',
                    'price' => 12000,
                ],
                [
                    'name' => 'LECHE ENTERA',
                    'quantity' => 2,
                    // unit omitted -> defaults to 'u'
                    'price' => 1500,
                ],
            ],
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true);

        $listId = $createRes->json('data.id');
        $items = $createRes->json('data.items');
        $byName = collect($items)->keyBy('name');

        $this->assertEquals(250.0, $byName['JAMON COCIDO']['quantity']);
        $this->assertSame('g', $byName['JAMON COCIDO']['unit']);
        $this->assertEquals(1.5, $byName['ASADO']['quantity']);
        $this->assertSame('kg', $byName['ASADO']['unit']);
        $this->assertEquals(2.0, $byName['LECHE ENTERA']['quantity']);
        $this->assertSame('u', $byName['LECHE ENTERA']['unit']);

        // Update single item unit from u -> kg with decimal quantity
        $lecheId = $byName['LECHE ENTERA']['id'];
        $updateRes = $this->withHeaders($headers)->patchJson("/api/list/{$listId}/item/{$lecheId}", [
            'quantity' => 0.75,
            'unit' => 'kg',
        ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.quantity', 0.75)
            ->assertJsonPath('data.unit', 'kg');
    }

    public function test_invalid_unit_or_non_positive_quantity_returns_422(): void
    {
        $user = User::firstOrFail();
        $headers = $this->authHeadersFor($user);

        $this->withHeaders($headers)->postJson('/api/lists', [
            'product_list' => [
                [
                    'name' => 'QUESO',
                    'quantity' => 250,
                    'unit' => 'litros_invalido',
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['product_list.0.unit']);

        $this->withHeaders($headers)->postJson('/api/lists', [
            'product_list' => [
                [
                    'name' => 'QUESO',
                    'quantity' => 0,
                    'unit' => 'g',
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['product_list.0.quantity']);
    }
}
