<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_root_serves_the_patient_pwa_draw_page(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('CareQ Virtual Queue');
    }
}
