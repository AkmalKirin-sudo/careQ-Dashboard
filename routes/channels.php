<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

/*
 * The per-ticket channel (ticket.{uuid}) used by the patient PWA is a
 * public channel secured by capability: the ticket UUID is an
 * unguessable token that only the patient holding the ticket knows, so
 * no authorization callback is required (patients have no accounts).
 */
