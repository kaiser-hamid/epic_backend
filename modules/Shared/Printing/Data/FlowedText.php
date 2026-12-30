<?php

namespace Modules\Shared\Printing\Data;

/**
 * A comma-separated text of any length that runs over several lines of a label, each line being a template variable
 * (`V02`, then `V03`). See `LabelRenderer::render()`.
 */
final readonly class FlowedText
{
    /**
     * @param  list<string>  $variables  the lines, top to bottom
     */
    public function __construct(
        public string $text,
        public array $variables,
    ) {}
}
