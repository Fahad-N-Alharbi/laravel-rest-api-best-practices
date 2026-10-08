<?php

namespace App\Http\Resources;

class ProjectCollection extends PaginatedCollection
{
    public $collects = ProjectResource::class;
}
