<?php

use Intaro\PinbaBundle\EventListener\ScriptNameConfigureListener;
use Intaro\PinbaBundle\IntaroPinbaBundle;
use Intaro\PinbaBundle\Stopwatch\Stopwatch;
use Intaro\PinbaBundle\Stopwatch\StopwatchEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;

final class BundleIntegrationTest extends TestCase
{
    private IntegrationKernel $kernel;
    private mixed $exceptionHandler;
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->exceptionHandler = set_exception_handler(null);
        restore_exception_handler();
        $this->cacheDir = sys_get_temp_dir() . '/pinba-integration-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        try {
            $this->kernel->shutdown();
        } finally {
            // Older FrameworkBundle releases register a handler during boot.
            $handler = set_exception_handler(null);
            restore_exception_handler();
            if ($handler !== $this->exceptionHandler) {
                restore_exception_handler();
            }

            (new Filesystem())->remove($this->cacheDir);
        }
    }

    public function testBootsWithoutTwigAndDispatchesRequestEvents(): void
    {
        $this->kernel = new IntegrationKernel($this->cacheDir, false);
        $this->kernel->boot();

        $container = $this->kernel->getContainer();
        self::assertSame('database.example', $container->getParameter('intaro_pinba.doctrine.database_host'));
        self::assertInstanceOf(Stopwatch::class, $container->get('intaro_pinba.stopwatch'));

        $dispatcher = $container->get('event_dispatcher');
        $pinbaListeners = array_filter(
            $dispatcher->getListeners(KernelEvents::REQUEST),
            static fn($listener) => is_array($listener) && $listener[0] instanceof ScriptNameConfigureListener,
        );
        self::assertCount(1, $pinbaListeners);

        foreach ([Kernel::MAIN_REQUEST, Kernel::SUB_REQUEST] as $type) {
            $event = new RequestEvent($this->kernel, Request::create('/health'), $type);
            $dispatcher->dispatch($event, KernelEvents::REQUEST);
        }
    }

    public function testTimesTwigRendering(): void
    {
        $twig = $this->createTwig('hello.twig', 'Hello {{ name }}');

        self::assertSame('Hello Symfony', $twig->render('hello.twig', ['name' => 'Symfony']));
    }

    public function testStopsTwigTimerWhenRenderingFails(): void
    {
        $twig = $this->createTwig('broken.twig', '{{ missing.value }}');
        $twig->enableStrictVariables();

        $this->expectException(RuntimeError::class);
        $twig->render('broken.twig');
    }

    private function createTwig(string $template, string $source): Environment
    {
        $event = $this->createMock(StopwatchEvent::class);
        $event->expects($this->once())->method('stop');

        $stopwatch = $this->createMock(Stopwatch::class);
        $stopwatch->expects($this->once())->method('start')->with([
            'server' => 'localhost',
            'group' => 'twig::render',
            'twig_template' => $template,
        ])->willReturn($event);

        $this->kernel = new IntegrationKernel($this->cacheDir, true);
        $this->kernel->boot();

        $container = $this->kernel->getContainer();
        $container->set('intaro_pinba.stopwatch', $stopwatch);

        $twig = $container->get('twig');
        $twig->setLoader(new ArrayLoader([$template => $source]));

        return $twig;
    }
}

final class IntegrationKernel extends Kernel
{
    public function __construct(private string $cacheDir, private bool $withTwig)
    {
        parent::__construct('prod', false);
    }

    public function getCacheDir(): string
    {
        return $this->cacheDir;
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new IntaroPinbaBundle();

        if ($this->withTwig) {
            yield new TwigBundle();
        }
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', ['secret' => 'integration']);
            $container->loadFromExtension('intaro_pinba', [
                'doctrine' => ['database_host' => 'database.example'],
            ]);
        });
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(
            new class implements CompilerPassInterface {
                public function process(ContainerBuilder $container): void
                {
                    if ($container->hasDefinition('twig')) {
                        $container->getDefinition('intaro_pinba.stopwatch')->setSynthetic(true);
                        $container->getDefinition('twig')->setPublic(true);
                    }
                }
            }
        );
    }

    protected function getContainerClass(): string
    {
        return parent::getContainerClass() . ($this->withTwig ? 'WithTwig' : 'Standalone');
    }
}
