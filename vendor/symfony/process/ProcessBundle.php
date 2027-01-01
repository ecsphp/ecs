<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace ECSPrefix202701\Symfony\Component\Process;

use ECSPrefix202701\Symfony\Component\DependencyInjection\ContainerBuilder;
use ECSPrefix202701\Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use ECSPrefix202701\Symfony\Component\DependencyInjection\Kernel\RequiredBundle;
use ECSPrefix202701\Symfony\Component\DependencyInjection\Kernel\ServicesBundle;
use ECSPrefix202701\Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
#[RequiredBundle(ServicesBundle::class)]
class ProcessBundle extends AbstractBundle
{
    public function getPath(): string
    {
        return $this->path ??= __DIR__;
    }
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $configurator->import('Resources/config/process.php');
    }
}
