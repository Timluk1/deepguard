<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Project;
use App\Entity\ScanRun;
use App\Entity\User;
use App\Entity\Vulnerability;
use App\Enum\Severity;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Sends the scan report to the project owner when new CRITICAL/HIGH vulnerabilities appear.
 * Delivery is asynchronous: SendEmailMessage is routed to the "async" transport.
 */
final class ScanReportMailer
{
    private const NOTIFY_SEVERITIES = [Severity::Critical, Severity::High];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly RiskScoreCalculator $riskScoreCalculator,
        private readonly LoggerInterface $logger,
        private readonly string $mailerFrom,
    ) {
    }

    /**
     * @param list<Vulnerability> $newVulnerabilities
     *
     * @return bool whether an email has been queued
     */
    public function sendIfNeeded(Project $project, ScanRun $run, array $newVulnerabilities): bool
    {
        $important = array_values(array_filter(
            $newVulnerabilities,
            static fn (Vulnerability $v): bool => \in_array($v->getSeverity(), self::NOTIFY_SEVERITIES, true),
        ));
        if ([] === $important) {
            return false;
        }

        $recipient = self::emailOf($project->getOwner());
        if ('' === $recipient) {
            $this->logger->warning('Scan report skipped: project owner has no email', ['project' => $project->getId()]);

            return false;
        }

        usort($important, static fn (Vulnerability $a, Vulnerability $b): int => self::rank($b) <=> self::rank($a));

        $items = [];
        foreach ($important as $vulnerability) {
            $items[] = [
                'vulnerability' => $vulnerability,
                'packages' => $this->affectedPackages($project, $vulnerability),
            ];
        }

        $riskScore = $project->getRiskScore() ?? 0;

        $email = (new TemplatedEmail())
            ->from(Address::create($this->mailerFrom))
            ->to($recipient)
            ->subject(sprintf('DepGuard: новые критичные уязвимости в проекте «%s» (%d)', (string) $project->getName(), \count($items)))
            ->htmlTemplate('emails/scan_report.html.twig')
            ->context([
                'project' => $project,
                'run' => $run,
                'items' => $items,
                'newTotal' => \count($newVulnerabilities),
                'riskScore' => $riskScore,
                'riskGrade' => $this->riskScoreCalculator->gradeFor($riskScore),
            ]);

        $this->mailer->send($email);

        $this->logger->info('Scan report queued', [
            'project' => $project->getId(),
            'recipient' => $recipient,
            'vulnerabilities' => \count($items),
        ]);

        return true;
    }

    /**
     * @return list<string> "name@version" of the project's dependencies affected by the vulnerability
     */
    private function affectedPackages(Project $project, Vulnerability $vulnerability): array
    {
        $packages = [];
        foreach ($project->getDependencies() as $dependency) {
            if ($dependency->getVulnerabilities()->contains($vulnerability)) {
                $packages[] = (string) $dependency->getName().'@'.(string) $dependency->getVersion();
            }
        }

        return $packages;
    }

    private static function rank(Vulnerability $vulnerability): int
    {
        return self::severityRank($vulnerability->getSeverity());
    }

    private static function severityRank(?Severity $severity): int
    {
        return null !== $severity ? $severity->rank() : 0;
    }

    private static function emailOf(?User $owner): string
    {
        return null !== $owner ? (string) $owner->getEmail() : '';
    }
}
