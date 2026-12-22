<?php

declare(strict_types=1);

namespace NineRadius\Resource;

use NineRadius\Http\RequestOptions;
use NineRadius\Http\Transport;
use NineRadius\Model\RegulatorReport;
use NineRadius\Model\RegulatorReportFile;

/** Session reports for the regulator (who had which address when), monthly by schedule or on request. */
final class RegulatorReportsApi
{
    /** @readonly */
    private Crud $c;

    /** @internal */
    public function __construct(Transport $t)
    {
        $this->c = new Crud($t);
    }

    /** @return list<array<string, mixed>> the report layouts the server offers */
    public function presets(?RequestOptions $options = null): array
    {
        return $this->c->items('regulator-reports/presets', [], static fn (array $a): array => $a, $options);
    }

    /** @return array<string, mixed> schedule and retention */
    public function settings(?RequestOptions $options = null): array
    {
        return $this->c->send('GET', 'regulator-reports/settings', [], null, $options)->json();
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     */
    public function updateSettings(array $settings, ?RequestOptions $options = null): array
    {
        return $this->c->send('PUT', 'regulator-reports/settings', [], $settings, $options)->json();
    }

    /**
     * First rows and row count of a query, without making a file.
     *
     * @param array<string, mixed> $query preset, from, to, timezone, filter, reason, …
     *
     * @return array<string, mixed>
     */
    public function preview(array $query, ?RequestOptions $options = null): array
    {
        return $this->c->send('POST', 'regulator-reports/preview', [], $query, $options)->json();
    }

    /** @return list<RegulatorReport> the latest reports */
    public function list(?int $limit = null, ?RequestOptions $options = null): array
    {
        return $this->c->items('regulator-reports', ['limit' => $limit], static fn (array $a): RegulatorReport => RegulatorReport::fromArray($a), $options);
    }

    /**
     * Queues a report; poll get() until isDone().
     *
     * @param array<string, mixed> $data preset, from, to, reason (required), timezone, filter, format
     */
    public function create(array $data, ?RequestOptions $options = null): RegulatorReport
    {
        return RegulatorReport::fromArray($this->c->send('POST', 'regulator-reports', [], $data, $options)->json());
    }

    public function get(string $id, ?RequestOptions $options = null): RegulatorReport
    {
        return RegulatorReport::fromArray($this->c->send('GET', Crud::path('regulator-reports', $id), [], null, $options)->json());
    }

    public function delete(string $id, ?RequestOptions $options = null): void
    {
        $this->c->send('DELETE', Crud::path('regulator-reports', $id), [], null, $options);
    }

    /**
     * Downloads a finished report. $reason (10+ characters) goes to the audit
     * log. With $passphrase (12+ characters) the file is encrypted on the way
     * out. Not ready yet (or kept by another server) is a 409.
     */
    public function download(string $id, string $reason, ?string $passphrase = null, ?RequestOptions $options = null): RegulatorReportFile
    {
        $body = ['reason' => $reason];
        if ($passphrase !== null && $passphrase !== '') {
            $body['passphrase'] = $passphrase;
        }
        $options = ($options ?? new RequestOptions())->withHeaders(['Accept' => 'application/octet-stream, application/problem+json']);
        $r = $this->c->send('POST', Crud::path('regulator-reports', $id, 'download'), [], $body, $options);
        $name = null;
        $cd = $r->header('Content-Disposition');
        if ($cd !== null && preg_match('/filename="?([^";]+)"?/i', $cd, $m) === 1) {
            $name = $m[1];
        }

        return new RegulatorReportFile($r->body, $name, $r->header('X-Content-SHA256'), $r->header('X-Audit-Id'));
    }
}
