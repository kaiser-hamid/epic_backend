<?php

namespace Modules\Shared\TestCatalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A reserved (VIP) three-digit number of test item codes, reserved in every department at once: `100` keeps
 * `BC100`, `SR100`… for exams picked by hand; generated codes skip it.
 */
#[Table('sh_reserve_exam_codes')]
#[Fillable(['number'])]
final class ReservedExamNumber extends Model {}
