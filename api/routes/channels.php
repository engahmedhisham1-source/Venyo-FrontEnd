<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

/**
 * Private channel for restaurant owner notifications.
 * Authorizes if the authenticated user owns a restaurant with the given ID.
 */
Broadcast::channel('private-restaurant.{restaurantId}', function ($user, $restaurantId) {
    // Decode hashed ID if numeric not provided
    if (!is_numeric($restaurantId)) {
        $restaurantId = \App\Models\Restaurant::decodeId($restaurantId);
    }

    // Check if user is a restaurant owner
    $restaurant = \App\Models\Restaurant::find($restaurantId);
    return $restaurant && $restaurant->owner_id === $user->id;
});
