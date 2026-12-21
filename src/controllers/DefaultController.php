<?php

namespace trendyminds\reporter\controllers;

use Craft;
use craft\elements\Asset;
use craft\web\Controller;
use trendyminds\reporter\jobs\ExportJob;
use trendyminds\reporter\Reporter;

class DefaultController extends Controller
{
    protected array|int|bool $allowAnonymous = false;

    /**
     * The landing page controller that displays all available reports that can be exported.
     */
    public function actionIndex()
    {
        $this->requirePermission('accessPlugin-reporter');

        return $this->renderTemplate('reporter/index', [
            'displayName' => Reporter::getInstance()->getSettings()->displayName,
            'reports' => collect(Reporter::getInstance()->getSettings()->reports)
                ->map(fn ($i) => $i())
                ->filter(fn ($i, $key) => $key)
                ->map(fn ($i, $key) => [
                    'name' => $i['name'],
                    'handle' => $key,
                    'description' => $i['description'] ?? '',
                ])
                ->values()
                ->toArray(),
        ]);
    }

    /**
     * The list of all exported reports that can be downloaded, newest first. The template paginates the query.
     */
    public function actionExports()
    {
        $this->requirePermission('accessPlugin-reporter');

        $folderVolume = Reporter::getInstance()->getExportPath();

        return $this->renderTemplate('reporter/exports', [
            'reportsQuery' => Asset::find()
                ->folderId($folderVolume->id)
                ->filename('*.csv')
                ->orderBy(['dateCreated' => SORT_DESC])
                ->with(['uploader.photo'])
                ->limit(50),
        ]);
    }

    /**
     * The "run" action that triggers a new job to export a given report.
     */
    public function actionRun()
    {
        $this->requirePermission('accessPlugin-reporter');
        $this->requirePostRequest();

        $reportHandle = $this->request->getRequiredBodyParam('report');
        $userId = $this->request->getRequiredBodyParam('userId');
        $report = Reporter::getInstance()->getReport($reportHandle)();

        Craft::$app->getQueue()->push(
            new ExportJob([
                'handle' => $reportHandle,
                'name' => $report['name'],
                'userId' => $userId,
            ])
        );

        $this->setSuccessFlash("Running \"{$report['name']}\" report");

        return $this->redirectToPostedUrl();
    }
}
