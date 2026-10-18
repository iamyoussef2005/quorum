<?php

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Queue;

uses(DatabaseMigrations::class);

test('the standalone sandbox needs no broadcast or webhook worker', function () {
    config(['ledger.demo_enabled' => true]);
    Queue::fake();
    $this->get('/')->assertOk();
    Queue::assertNothingPushed();
});
