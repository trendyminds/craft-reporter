<?php

namespace trendyminds\reporter\jobs;

use Craft;
use craft\elements\Asset;
use craft\helpers\FileHelper;
use craft\helpers\StringHelper;
use craft\queue\BaseJob;
use trendyminds\reporter\Reporter;

class ExportJob extends BaseJob
{
    public $name;

    public $handle;

    public $userId;

    public function execute($queue): void
    {
        $uploadDirectory = Craft::$app->getPath()->getTempAssetUploadsPath();
        $fileName = $this->handle.'-'.StringHelper::UUID().'.csv';
        $filePath = $uploadDirectory.DIRECTORY_SEPARATOR.$fileName;

        Reporter::getInstance()->writeReport(
            $this->handle,
            $filePath,
            // Update the progress of the report to indicate something is happening
            fn (int $processed, int $total) => $this->setProgress(
                $queue,
                $processed / $total,
                "Exporting $processed of $total"
            )
        );

        /**
         * Create a new asset element using the file.
         */
        try {
            $folderVolume = Reporter::getInstance()->getExportPath();

            $asset = new Asset;
            $asset->tempFilePath = $filePath;
            $asset->title = $this->name;
            $asset->filename = $fileName;
            $asset->kind = 'application/csv';
            $asset->newFolderId = (int) $folderVolume->id;

            // Only set the uploader if we have a user ID to work with (we might not for console requests)
            if ($this->userId) {
                $asset->uploaderId = $this->userId;
            }

            $success = Craft::$app->elements->saveElement($asset);

            if ($success) {
                FileHelper::unlink($filePath);
            }
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    protected function defaultDescription(): string
    {
        return "Running \"{$this->name}\" report";
    }
}
