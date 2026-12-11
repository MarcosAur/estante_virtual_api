<?php

namespace App\Policies;

use App\Models\SeasonReview;
use App\Models\User;

class SeasonReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SeasonReview $review): bool
    {
        return $review->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, SeasonReview $review): bool
    {
        return $review->user_id === $user->id;
    }

    public function delete(User $user, SeasonReview $review): bool
    {
        return $review->user_id === $user->id;
    }
}
