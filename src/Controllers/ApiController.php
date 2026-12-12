<?php

namespace App\Controllers;

use App\Models\MembershipModel;

class ApiController
{
    public function __construct(private MembershipModel $memberships)
    {
    }

    public function upcoming(): never
    {
        jsonResponse($this->memberships->upcoming());
    }
}
