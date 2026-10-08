<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;

final class ProjectHasOpenIssues extends ApiException
{
    public function __construct()
    {
        parent::__construct(
            message: 'The project still has open or in-progress issues. Resolve or close them before deleting the project.',
            errorCode: 'project_has_open_issues',
            status: Response::HTTP_CONFLICT,
        );
    }
}
