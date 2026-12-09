<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

/*
 * Private per-ticket channel for the Phase 2 patient PWA.
 *
 * Phase 1: any authenticated clinic staff member may subscribe (for
 * debugging). In Phase 2 this will additionally authorize the patient
 * holding a signed ticket token instead of a user session.
 */
Broadcast::channel('ticket.{uuid}', function ($user, string $uuid) {
    return (bool) $user;
});
