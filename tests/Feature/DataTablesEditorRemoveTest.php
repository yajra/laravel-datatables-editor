<?php

namespace Yajra\DataTables\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Yajra\DataTables\Tests\TestCase;

class DataTablesEditorRemoveTest extends TestCase
{
    #[Test]
    public function it_can_process_remove_request()
    {
        $this->createUser();

        $response = $this->postJson('users', [
            'action' => 'remove',
            'data' => [
                1 => [
                    'name' => 'Taylor',
                    'email' => 'taylor@laravel.com',
                ],
            ],
        ]);

        $data = $response->json()['data'][0];

        $this->assertDatabaseMissing('users', ['id' => 1]);

        $this->assertArrayHasKey('id', $data);
        $this->assertEquals(1, $data['id']);
        $this->assertEquals('Taylor', $data['name']);
        $this->assertEquals('taylor@laravel.com', $data['email']);
    }

    #[Test]
    public function it_rolls_back_the_batch_when_the_second_remove_is_denied()
    {
        $this->createUser();
        $this->createUser([
            'name' => 'Jeffrey',
            'email' => 'jeffrey@laravel.com',
        ]);

        $level = DB::transactionLevel();
        auth()->setUser(new GenericUser(['id' => 1]));
        $checked = [];
        Gate::define('delete', function (GenericUser $user, $model) use (&$checked): bool {
            $checked[] = $model->getKey();

            return $model->getKey() === $user->getAuthIdentifier();
        });

        $response = $this->postJson('users', [
            'action' => 'remove',
            'data' => [
                1 => ['name' => 'Changed'],
                2 => [
                    'name' => 'Jeffrey',
                    'email' => 'jeffrey@laravel.com',
                ],
            ],
        ]);

        $response->assertStatus(400)->assertJsonPath('data', []);
        $this->assertSame([1, 2], $checked);
        $this->assertSame($level, DB::transactionLevel());
        $this->assertDatabaseHas('users', ['id' => 1, 'name' => 'Taylor']);
        $this->assertDatabaseHas('users', [
            'id' => 2,
            'name' => 'Jeffrey',
        ]);
    }

    #[Test]
    public function it_can_process_bulk_remove_request()
    {
        $this->createUser();
        $this->createUser([
            'name' => 'Jeffrey',
            'email' => 'jeffrey@laravel.com',
        ]);

        $this->assertDatabaseHas('users', ['id' => 1]);
        $this->assertDatabaseHas('users', ['id' => 2]);

        $response = $this->postJson('users', [
            'action' => 'remove',
            'data' => [
                1 => [
                    'name' => 'Taylor',
                    'email' => 'taylor@laravel.com',
                ],
                2 => [
                    'name' => 'Jeffrey',
                    'email' => 'jefrrey@laravel.com',
                ],
            ],
        ]);

        $this->assertDatabaseMissing('users', ['id' => 1]);
        $this->assertDatabaseMissing('users', ['id' => 2]);

        $data = $response->json()['data'][0];
        $this->assertArrayHasKey('id', $data);
        $this->assertEquals(1, $data['id']);
        $this->assertEquals('Taylor', $data['name']);
        $this->assertEquals('taylor@laravel.com', $data['email']);

        $data = $response->json()['data'][1];
        $this->assertArrayHasKey('id', $data);
        $this->assertEquals(2, $data['id']);
        $this->assertEquals('Jeffrey', $data['name']);
        $this->assertEquals('jeffrey@laravel.com', $data['email']);
    }
}
