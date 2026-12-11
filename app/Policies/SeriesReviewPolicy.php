<?php

namespace App\Policies;

use App\Models\SeriesReview;
use App\Models\User;

class SeriesReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, SeriesReview $review): bool
    {
        return $review->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, SeriesReview $review): bool
    {
        return $review->user_id === $user->id;
    }

    public function delete(User $user, SeriesReview $review): bool
    {
        return $review->user_id === $user->id;
    }
}
