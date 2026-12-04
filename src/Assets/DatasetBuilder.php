<?php
declare(strict_types = 1);

namespace Slothsoft\Amber\Assets;

use Slothsoft\Amber\AmberUser;
use Slothsoft\Amber\CLI\AmbTool;
use Slothsoft\Amber\Controller\EditorController;
use Slothsoft\Amber\Controller\EditorParameters;
use Slothsoft\Amber\ParameterFilters\ResourceParameterFilter;
use Slothsoft\Core\IO\Writable\ChunkWriterInterface;
use Slothsoft\Core\IO\Writable\Delegates\ChunkWriterFromChunkWriterDelegate;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\ChunkWriterResultBuilder;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\NullResultBuilder;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\ProxyResultBuilder;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Savegame\Build\BuildableInterface;
use Slothsoft\Savegame\Build\BuilderInterface;
use Slothsoft\Savegame\Build\ReadOnlyDataset;
use Slothsoft\Savegame\Build\XmlBuilder;
use Slothsoft\Savegame\Editor;
use Slothsoft\Savegame\EditorConfig;

final class DatasetBuilder implements ExecutableBuilderStrategyInterface {
    private const EXCLUDED_ATTRIBUTES = ['position', 'bit', 'encoding'];
    
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args): ExecutableStrategies {
        if (! AmbTool::isSupported()) {
            return new ExecutableStrategies(new NullResultBuilder());
        }
        
        $repository = $args->get(ResourceParameterFilter::PARAM_REPOSITORY);
        $game = $args->get(ResourceParameterFilter::PARAM_GAME);
        $version = $args->get(ResourceParameterFilter::PARAM_VERSION);
        $user = $args->get(ResourceParameterFilter::PARAM_USER);
        
        $infosetId = $args->get(ResourceParameterFilter::PARAM_INFOSET_ID);
        $archiveId = $args->get(ResourceParameterFilter::PARAM_ARCHIVE_ID);
        $fileId = $args->get(ResourceParameterFilter::PARAM_FILE_ID);
        
        $parameters = new EditorParameters($repository, $game, $version, $user, $infosetId);
        
        if ($infosetId === '') {
            $url = $parameters->getStaticInfosetUrl();
            $resultBuilder = new ProxyResultBuilder(Module::resolveToExecutable($url));
            return new ExecutableStrategies($resultBuilder);
        }
        
        $controller = new EditorController();
        
        $config = $controller->createEditorConfig($parameters);
        
        $archive = $archiveId === '' && $fileId === '' ? null : $archiveId;
        $file = $fileId === '' ? null : $fileId;
        $filename = implode('.', array_filter([$infosetId, $archive, $file], static fn(?string $part): bool => $part !== null)) . '.xml';
        $writer = new ChunkWriterFromChunkWriterDelegate(function () use ($config, $archive, $file, $user): ChunkWriterInterface {
            if ($user === AmberUser::DEFAULT_ID) {
                $dataset = ReadOnlyDataset::fromRepository($config, $archive, $file, self::EXCLUDED_ATTRIBUTES);
                if ($dataset !== null) {
                    return $dataset;
                }
            }
            return $this->loadEditorXml($config, $archive, $file);
        });
        return new ExecutableStrategies(new ChunkWriterResultBuilder($writer, $filename));
    }
    
    private function loadEditorXml(EditorConfig $config, ?string $archive, ?string $file): BuilderInterface {
        $editor = new Editor($config);
        if ($archive === null) {
            $node = $editor->loadSavegame(true, true);
        } elseif ($file === null) {
            $node = $editor->loadArchive($archive, true);
        } else {
            $node = $editor->loadFile($archive, $file);
        }
        return $this->createXmlBuilder((string) $config->cacheDirectory, $node);
    }
    
    private function createXmlBuilder(string $cacheDirectory, BuildableInterface $node): BuilderInterface {
        $builder = new XmlBuilder($node);
        $builder->registerAttributeBlacklist(self::EXCLUDED_ATTRIBUTES);
        $builder->setCacheDirectory($cacheDirectory);
        
        return $builder;
    }
}

