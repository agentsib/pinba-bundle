<?php

namespace Intaro\PinbaBundle\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

#[YieldReady]
final class TimingNode extends Node
{
    public function __construct(Node $body, bool $start)
    {
        parent::__construct(['body' => $body], ['start' => $start]);
    }

    public function compile(Compiler $compiler): void
    {
        if ($this->getAttribute('start')) {
            $compiler
                ->write('$intaroPinbaTimer = $this->env->getExtension(')
                ->string(TimingExtension::class)
                ->raw(")->start(\$this->getTemplateName());\n")
                ->write("try {\n")
                ->indent()
                ->subcompile($this->getNode('body'));

            return;
        }

        $compiler
            ->subcompile($this->getNode('body'))
            ->outdent()
            ->write("} finally {\n")
            ->indent()
            ->write("\$intaroPinbaTimer->stop();\n")
            ->outdent()
            ->write("}\n");
    }
}
