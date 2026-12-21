<?php

namespace Modules\Lab\Enums;

enum LabAuditAction: string
{
    case OrderOpened = 'lab.order.opened';
    case TestsAdded = 'lab.order.tests_added';
    case TestsCancelled = 'lab.order.tests_cancelled';
    case SamplesCollected = 'lab.sample.collected';
    case SampleSplit = 'lab.sample.split';
}
