<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use InvalidArgumentException;
use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\InquiryStore;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;

/**
 * Inquiries & Consultation Requests CRM Controller.
 */
final class InquiriesController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function index(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            $action = trim((string) ($_POST['action'] ?? ''));
            $this->handlePost($action);
            return;
        }

        $filters = $this->extractFilters($_GET);
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';

        if (trim((string) ($_GET['export'] ?? '')) === 'csv') {
            $this->exportCsv($filters, $timezone);
        }

        $listResult = $this->app->inquiries->listInquiries($filters, 200, 0);
        $statusCounts = $this->app->inquiries->statusCounts();

        $selectedId = (int) ($_GET['id'] ?? 0);
        $selectedInquiry = $selectedId > 0 ? $this->app->inquiries->findById($selectedId) : null;
        if ($selectedId > 0 && $selectedInquiry === null) {
            Flash::add('warning', 'پروندهٔ درخواست مورد نظر یافت نشد یا حذف شده است.');
        }

        $serviceOptions = InquiryStore::defaultServiceLabelsFa();
        foreach ($this->app->products->all() as $prod) {
            $slug = (string) ($prod['slug'] ?? '');
            $pdata = is_array($prod['data'] ?? null) ? $prod['data'] : [];
            $title = trim((string) ($pdata['title_fa'] ?? $prod['title'] ?? ''));
            if ($slug !== '' && $title !== '' && !isset($serviceOptions[$slug])) {
                $serviceOptions[$slug] = $title;
            }
        }

        echo $this->app->view->render('inquiries', [
            'pageTitle'       => 'درخواست‌های مشاوره و بازدید',
            'activeNav'       => 'inquiries',
            'user'            => $this->app->auth->currentUser(),
            'timezone'        => $timezone,
            'filters'         => $filters,
            'items'           => $listResult['items'],
            'totalMatching'   => $listResult['total'],
            'statusCounts'    => $statusCounts,
            'selectedInquiry' => $selectedInquiry,
            'statuses'        => InquiryStore::statuses(),
            'requestKinds'    => InquiryStore::requestKinds(),
            'preferredTimes'  => InquiryStore::preferredTimes(),
            'serviceOptions'  => $serviceOptions,
            'newInquiriesCount' => (int) ($statusCounts[InquiryStore::STATUS_NEW] ?? 0),
        ]);
    }

    /**
     * @param array<string, mixed> $source
     * @return array<string, string>
     */
    private function extractFilters(array $source): array
    {
        $status = trim((string) ($source['status'] ?? 'active'));
        $validStatuses = array_merge(['active', 'all'], array_keys(InquiryStore::statuses()));
        if (!in_array($status, $validStatuses, true)) {
            $status = 'active';
        }

        $lang = trim((string) ($source['lang'] ?? ''));
        if (!in_array($lang, ['', 'fa', 'en'], true)) {
            $lang = '';
        }

        $kind = trim((string) ($source['kind'] ?? ''));
        if ($kind !== '' && !array_key_exists($kind, InquiryStore::requestKinds())) {
            $kind = '';
        }

        return [
            'status'  => $status,
            'q'       => trim((string) ($source['q'] ?? '')),
            'service' => trim((string) ($source['service'] ?? '')),
            'lang'    => $lang,
            'kind'    => $kind,
        ];
    }

    /**
     * @param array<string, string> $filters
     * @return array<string, string>
     */
    private function buildRedirectQuery(array $filters, ?int $id = null): array
    {
        $params = [];
        if (($filters['status'] ?? 'active') !== 'active') {
            $params['status'] = $filters['status'];
        }
        foreach (['q', 'service', 'lang', 'kind'] as $k) {
            if (($filters[$k] ?? '') !== '') {
                $params[$k] = $filters[$k];
            }
        }
        if ($id !== null && $id > 0) {
            $params['id'] = (string) $id;
        }
        return $params;
    }

    private function handlePost(string $action): never
    {
        $user = $this->app->auth->currentUser();
        $userId = (int) ($user['id'] ?? 0);
        $username = (string) ($user['username'] ?? 'admin');
        $filters = $this->extractFilters($_POST);

        switch ($action) {
            case 'update_inquiry': {
                $id = (int) ($_POST['id'] ?? 0);
                $status = trim((string) ($_POST['new_status'] ?? ''));
                $priority = trim((string) ($_POST['priority'] ?? InquiryStore::PRIORITY_NORMAL));
                $adminNotes = (string) ($_POST['admin_notes'] ?? '');
                $eventNote = (string) ($_POST['event_note'] ?? '');

                try {
                    $ok = $this->app->inquiries->updateInquiry($id, $status, $priority, $adminNotes, $eventNote, $userId, $username);
                    if ($ok) {
                        Flash::add('success', 'وضعیت پرونده و یادداشت با موفقیت ثبت شد.');
                    } else {
                        Flash::add('error', 'درخواست مورد نظر یافت نشد.');
                    }
                } catch (InvalidArgumentException $e) {
                    Flash::add('error', $e->getMessage());
                }
                $this->app->router->redirect(Router::url($this->app->config, 'inquiries', $this->buildRedirectQuery($filters, $id)));
            }

            case 'quick_status': {
                $id = (int) ($_POST['id'] ?? 0);
                $status = trim((string) ($_POST['new_status'] ?? ''));
                $returnToId = !empty($_POST['stay_on_detail']) ? $id : null;
                try {
                    if ($this->app->inquiries->quickTransition($id, $status, $userId, $username)) {
                        $label = InquiryStore::statuses()[$status] ?? $status;
                        Flash::add('success', 'وضعیت درخواست به «' . $label . '» تغییر یافت.');
                    } else {
                        Flash::add('error', 'درخواست مورد نظر یافت نشد.');
                    }
                } catch (InvalidArgumentException $e) {
                    Flash::add('error', $e->getMessage());
                }
                $this->app->router->redirect(Router::url($this->app->config, 'inquiries', $this->buildRedirectQuery($filters, $returnToId)));
            }

            case 'bulk_status': {
                $idsRaw = is_array($_POST['selected_ids'] ?? null) ? $_POST['selected_ids'] : [];
                $ids = array_values(array_filter(array_map('intval', $idsRaw), static fn (int $n): bool => $n > 0));
                $bulkOp = trim((string) ($_POST['bulk_op'] ?? ''));

                if ($ids === []) {
                    Flash::add('warning', 'حداقل یک درخواست را انتخاب کنید.');
                } elseif (!array_key_exists($bulkOp, InquiryStore::statuses())) {
                    Flash::add('error', 'عملیات گروهی معتبر انتخاب نشده است.');
                } else {
                    try {
                        $count = $this->app->inquiries->bulkSetStatus($ids, $bulkOp, $userId, $username);
                        $label = InquiryStore::statuses()[$bulkOp] ?? $bulkOp;
                        Flash::add('success', JalaliDate::toPersianDigits($count) . ' درخواست به وضعیت «' . $label . '» منتقل شد.');
                    } catch (InvalidArgumentException $e) {
                        Flash::add('error', $e->getMessage());
                    }
                }
                $this->app->router->redirect(Router::url($this->app->config, 'inquiries', $this->buildRedirectQuery($filters)));
            }

            case 'delete_inquiry': {
                $id = (int) ($_POST['id'] ?? 0);
                try {
                    if ($this->app->inquiries->deleteArchived($id, $userId, $username)) {
                        Flash::add('success', 'درخواست بایگانی‌شده برای همیشه حذف شد.');
                    } else {
                        Flash::add('error', 'درخواست مورد نظر یافت نشد.');
                    }
                } catch (InvalidArgumentException $e) {
                    Flash::add('error', $e->getMessage());
                }
                $this->app->router->redirect(Router::url($this->app->config, 'inquiries', $this->buildRedirectQuery($filters)));
            }

            default:
                Flash::add('error', 'عملیات درخواستی معتبر نیست.');
                $this->app->router->redirect(Router::url($this->app->config, 'inquiries', $this->buildRedirectQuery($filters)));
        }
    }

    /**
     * @param array<string, string> $filters
     */
    private function exportCsv(array $filters, string $timezone): never
    {
        $rows = $this->app->inquiries->exportRows($filters);
        $user = $this->app->auth->currentUser();
        $this->app->audit->record(
            (int) ($user['id'] ?? 0),
            (string) ($user['username'] ?? 'admin'),
            'inquiry_export',
            'inquiry',
            'csv',
            ['count' => count($rows), 'filters' => $filters]
        );

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ndt-inquiries-' . gmdate('Ymd-His') . '.csv"');
        header('X-Content-Type-Options: nosniff');

        $statuses = InquiryStore::statuses();
        $kinds = InquiryStore::requestKinds();
        $times = InquiryStore::preferredTimes();

        $out = fopen('php://output', 'wb');
        if ($out !== false) {
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'RefCode', 'Status', 'Priority', 'Lang', 'Source', 'Name',
                'PhoneNormalized', 'PhoneRaw', 'ServiceKey', 'ServiceLabel',
                'RequestKind', 'District', 'PreferredTime', 'Dimensions',
                'Description', 'AdminNotes', 'CreatedAt_Jalali', 'CreatedAt_UTC', 'IP',
            ]);
            foreach ($rows as $row) {
                $st = (string) ($row['status'] ?? '');
                $kd = (string) ($row['request_kind'] ?? '');
                $pt = (string) ($row['preferred_time'] ?? '');
                $cells = [
                    (string) ($row['ref_code'] ?? ''),
                    $statuses[$st] ?? $st,
                    (string) ($row['priority'] ?? ''),
                    (string) ($row['lang'] ?? ''),
                    (string) ($row['source_page'] ?? ''),
                    (string) ($row['name'] ?? ''),
                    (string) ($row['phone_normalized'] ?? ''),
                    (string) ($row['phone_raw'] ?? ''),
                    (string) ($row['service_key'] ?? ''),
                    (string) ($row['service_label'] ?? ''),
                    $kinds[$kd] ?? $kd,
                    (string) ($row['district'] ?? ''),
                    $times[$pt] ?? $pt,
                    (string) ($row['dimensions'] ?? ''),
                    (string) ($row['description'] ?? ''),
                    (string) ($row['admin_notes'] ?? ''),
                    JalaliDate::formatDateTime((string) ($row['created_at'] ?? ''), $timezone, false),
                    (string) ($row['created_at'] ?? ''),
                    (string) ($row['ip_address'] ?? ''),
                ];
                fputcsv($out, array_map([InquiryStore::class, 'safeCsvCell'], $cells));
            }
            fclose($out);
        }
        exit;
    }
}
