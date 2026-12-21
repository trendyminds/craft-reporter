<?php

namespace trendyminds\reporter;

use Craft;
use craft\base\Model;
use craft\base\Plugin;
use craft\events\RegisterUrlRulesEvent;
use craft\models\VolumeFolder;
use craft\web\UrlManager;
use League\Fractal\Manager;
use League\Fractal\Resource\Collection;
use yii\base\Event;

class Reporter extends Plugin
{
    public bool $hasCpSection = true;

    public function init()
    {
        parent::init();

        // Setup routes for the plugin
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function (RegisterUrlRulesEvent $event) {
                $event->rules['reporter'] = 'reporter/default/index';
                $event->rules['reporter/exports'] = 'reporter/default/exports';
            }
        );
    }

    /**
     * Request a specific report by name
     *
     *
     * @return array|null
     */
    public function getReport(string $name)
    {
        return $this->getSettings()->reports[$name] ?? null;
    }

    /**
     * Returns the VolumeFolder for exports from the config settings.
     *
     * @return VolumeFolder
     */
    public function getExportPath()
    {
        $volume = Craft::$app->getVolumes()->getVolumeByHandle(
            $this->getSettings()->volume ?? ''
        );

        if (! $volume) {
            throw new \Exception('Your volume is invalid. Please make sure a volume value is set in your config and the volume handle is valid.');
        }

        $path = trim($this->getSettings()->folder ?? '', '/');

        // Only append a trailing slash if we don't have an empty string
        if ($path) {
            $path .= '/';
        }

        /** @var VolumeFolder */
        $folder = Craft::$app->getAssets()->findFolder([
            'path' => $path,
            'volumeId' => $volume->id,
        ]);

        if (! $folder) {
            throw new \Exception('Your folder path is invalid. Please make sure a folder value is set in your config and the path is valid.');
        }

        return $folder;
    }

    /**
     * Returns the data for a report given a report handle
     *
     * @param  string  $report  The name of the report to fetch
     * @return object An object containing the query, the transformer to use when iterating over each row,
     *                and the optional beforeBatch callback
     */
    public function getReportData(string $report): object
    {
        $config = $this->getReport($report)();

        $elementType = $config['elementType'];
        $query = $elementType::find();
        Craft::configure($query, $config['criteria']);

        return (object) [
            'query' => $query,
            'transformer' => $config['transformer'],
            'beforeBatch' => $config['beforeBatch'] ?? null,
        ];
    }

    /**
     * Writes a report to a CSV file, one batch of elements at a time
     *
     * @param  string  $report  The name of the report to write
     * @param  string  $path  The file to write the CSV to
     * @param  callable|null  $onProgress  Called after each batch with the number of elements processed and the total
     */
    public function writeReport(string $report, string $path, ?callable $onProgress = null): void
    {
        $data = $this->getReportData($report);

        // count() ignores limit and offset, so apply them ourselves to get the number of rows the batch will return
        $total = max(0, $data->query->count() - ($data->query->offset ?? 0));

        if ($data->query->limit !== null) {
            $total = min($total, $data->query->limit);
        }

        $processed = 0;
        $hasHeaders = false;
        $output = fopen($path, 'w');

        foreach ($data->query->batch($this->getSettings()->batchSize) as $elements) {
            // Let the report load whatever this batch needs in a few queries instead of one per element
            if ($data->beforeBatch) {
                ($data->beforeBatch)($elements);
            }

            $resource = new Collection($elements, $data->transformer);
            $rows = (new Manager)->createData($resource)->toArray()['data'];

            // Filter out any empty arrays (in case the user is returning an empty array to skip over it)
            foreach (collect($rows)->filter()->values()->all() as $row) {
                // The first row's keys become the CSV's headers
                if (! $hasHeaders) {
                    fputcsv($output, array_keys($row));
                    $hasHeaders = true;
                }

                fputcsv($output, $row);
            }

            $processed += count($elements);

            if ($onProgress) {
                $onProgress($processed, $total);
            }
        }

        fclose($output);
    }

    /**
     * The plugin settings
     *
     * @return void
     */
    protected function createSettingsModel(): ?Model
    {
        return new Settings;
    }
}
