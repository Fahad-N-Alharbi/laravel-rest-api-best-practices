<?php

namespace App\Http\Resources;

class IssueCollection extends PaginatedCollection
{
    public $collects = IssueResource::class;
}
