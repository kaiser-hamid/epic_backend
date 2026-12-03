<?php

namespace Modules\Shared\Notification\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Shared\Notification\Http\Resources\SmsLogResource;
use Modules\Shared\Notification\Queries\ListSmsLogs;

final class SmsLogController
{
    public function __construct(private readonly ListSmsLogs $listSmsLogs) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return SmsLogResource::collection($this->listSmsLogs->get($request));
    }
}
