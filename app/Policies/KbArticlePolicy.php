<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\KbArticle;
use App\Models\User;

class KbArticlePolicy
{
    public function manage(User $user, ?KbArticle $article = null): bool
    {
        return $user->can(Permission::TicketsManage->value)
            || $user->can(Permission::ContentManage->value);
    }
}
