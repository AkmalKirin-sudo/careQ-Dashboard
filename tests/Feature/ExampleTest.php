<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_root_redirects_to_the_patient_pwa(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('patient.queue'));
    }
}
