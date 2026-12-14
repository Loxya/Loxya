<?php
declare(strict_types=1);

namespace Loxya\Tests\Command\Sync;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Loxya\Console\Command\Sync\ReportingCommand;
use Loxya\Models\InvoiceReportingStatusEntry;
use Loxya\Models\User;
use Loxya\Services\Cloud;
use Loxya\Services\Cloud\Data\InvoiceReportingEvent;
use Loxya\Services\Cloud\Data\InvoiceReportingEvents;
use Loxya\Services\Mailer;
use Loxya\Support\Invoicing\InvoiceReportingStatus;
use Loxya\Tests\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

final class ReportingTest extends TestCase
{
    public function testNotifiesIssuesOnce(): void
    {
        static::setNow(Carbon::create(2021, 2, 20, 12, 0, 0));

        // - La transmission de la facture #5 rapporte deux anomalies d'un coup.
        $makeStep = static fn (string $xid, InvoiceReportingStatus $status) => (
            new InvoiceReportingEvent(
                $xid,
                'e4c3b771-e08b-4279-9814-f439c234c7e7',
                CarbonImmutable::create(2021, 2, 18, 10, 0, 0),
                $status,
                null,
                null,
                null,
            )
        );
        $read = [];
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('getInvoiceReportingEvents')->willReturn(
            new InvoiceReportingEvents(
                [
                    $makeStep('step-rejected', InvoiceReportingStatus::REJECTED),
                    $makeStep('step-refused', InvoiceReportingStatus::REFUSED),
                ],
                [],
                [],
                false,
            ),
        );
        $cloud->method('markInvoiceReportingEventsRead')->willReturnCallback(
            static function (array $reportingStatusXids, array $paymentStatusXids) use (&$read): void {
                $read[] = [$reportingStatusXids, $paymentStatusXids];
            },
        );
        container()->set(Cloud::class, $cloud);

        $mailer = new Mailer();
        $output = new BufferedOutput();
        $code = (new ReportingCommand($mailer))->run(new ArrayInput([]), $output);

        $this->assertSame(Command::SUCCESS, $code);
        $this->assertStringContainsString(
            "Signalement de 1 anomalie(s) de transmission...",
            $output->fetch(),
        );
        $this->assertSame([[['step-rejected', 'step-refused'], []]], $read);

        // - Les deux anomalies ne valent qu'un signalement pour la facture.
        $sent = $mailer->getSent();
        $this->assertCount(1, $sent);
        $this->assertSame(['tester@loxya.com'], $sent[0]['recipients']);
        $this->assertSame("An invoice requires your attention", $sent[0]['subject']);
        $this->assertMatchesHtmlSnapshot($sent[0]['message']);

        // - Rendues à nouveau (ex. faute d'avoir été marquées comme lues), elles ne sont plus signalées.
        $mailer = new Mailer();
        $output = new BufferedOutput();
        $code = (new ReportingCommand($mailer))->run(new ArrayInput([]), $output);
        $this->assertSame(Command::SUCCESS, $code);
        $this->assertCount(0, $mailer->getSent());
    }

    public function testNotifiesWarningAndErrorIssues(): void
    {
        static::setNow(Carbon::create(2021, 6, 5, 12, 0, 0));

        // - Le destinataire des signalements est francophone.
        User::query()->whereKey(1)->update(['language' => 'fr']);

        // - La transmission de la facture #4 n'a pas encore été rejetée.
        InvoiceReportingStatusEntry::query()
            ->where('status', InvoiceReportingStatus::REJECTED->value)
            ->delete();

        // - L'une est suspendue (une action est attendue), l'autre a été refusée
        //   (la transmission a échoué).
        $makeStep = static fn (string $reportingXid, InvoiceReportingStatus $status) => (
            new InvoiceReportingEvent(
                $reportingXid,
                $reportingXid,
                CarbonImmutable::create(2021, 6, 4, 10, 0, 0),
                $status,
                $status === InvoiceReportingStatus::REFUSED
                    ? 'UNKNOWN_TRANSACTION'
                    : null,
                null,
                null,
            )
        );
        $cloud = $this->createStub(Cloud::class);
        $cloud->method('hasSubscription')->willReturn(true);
        $cloud->method('getInvoiceReportingEvents')->willReturn(
            new InvoiceReportingEvents(
                [
                    $makeStep('6cacedaf-5a1e-4747-8f37-8b4969c4a77c', InvoiceReportingStatus::SUSPENDED),
                    $makeStep('e4c3b771-e08b-4279-9814-f439c234c7e7', InvoiceReportingStatus::REFUSED),
                ],
                [],
                [],
                false,
            ),
        );
        container()->set(Cloud::class, $cloud);

        $mailer = new Mailer();
        $output = new BufferedOutput();
        $code = (new ReportingCommand($mailer))->run(new ArrayInput([]), $output);

        $this->assertSame(Command::SUCCESS, $code, $output->fetch());

        // - Les deux anomalies ne valent qu'un signalement, qui les
        //   porte toutes les deux avec leur gravité respective.
        $sent = $mailer->getSent();
        $this->assertCount(1, $sent);
        $this->assertSame(['tester@loxya.com'], $sent[0]['recipients']);
        $this->assertSame("Des factures nécessitent votre attention", $sent[0]['subject']);
        $this->assertMatchesHtmlSnapshot($sent[0]['message']);
    }
}
