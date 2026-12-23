<?php

namespace Intaro\PinbaBundle\Twig;

use Intaro\PinbaBundle\Stopwatch\Stopwatch;
use Intaro\PinbaBundle\Stopwatch\StopwatchEvent;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\NodeVisitor\NodeVisitorInterface;

final class TimingExtension extends AbstractExtension implements NodeVisitorInterface
{
    public function __construct(private Stopwatch $stopwatch)
    {
    }

    public function getNodeVisitors(): array
    {
        return [$this];
    }

    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ModuleNode) {
            $node->setNode('display_start', new TimingNode($node->getNode('display_start'), true));
            $node->setNode('display_end', new TimingNode($node->getNode('display_end'), false));
        }

        return $node;
    }

    public function getPriority(): int
    {
        return 0;
    }

    public function start(string $template): StopwatchEvent
    {
        return $this->stopwatch->start([
            'server' => 'localhost',
            'group' => 'twig::render',
            'twig_template' => $template,
        ]);
    }
}
