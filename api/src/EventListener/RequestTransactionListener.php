<?php

namespace App\EventListener;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\KernelEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Wraps a database transaction around all SQL statements in the whole request.
 */
final readonly class RequestTransactionListener implements EventSubscriberInterface, ResetInterface {
    public const RESUME_TRANSACTION_PRIORITY = 191;

    private \SplStack $transactionLevelStack;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger
    ) {
        $this->transactionLevelStack = new \SplStack();
    }

    /** @noinspection PhpArrayShapeAttributeCanBeAddedInspection */
    public static function getSubscribedEvents(): array {
        return [
            // Symfony Event-Call-Order is:
            //
            // Normal Request:
            // - KernelEvents::REQUEST
            //    -> Start Transaction
            // - KernelEvents::RESPONSE
            //    -> Commit
            //
            // Bad Request (with Exception):
            // - KernelEvents::REQUEST
            //    -> Start Transaction
            // - KernelEvents::EXCEPTION
            //    -> Rollback
            // - KernelEvents::RESPONSE
            //    -> Noop

            // startTransaction runs before the CORS listener (250), which answers
            // preflight requests early. resumeTransactionAfterIdleClose runs right after
            // Symfony's IdleConnection listener (192), see there.
            KernelEvents::REQUEST => [
                ['startTransaction', 251],
                ['resumeTransactionAfterIdleClose', self::RESUME_TRANSACTION_PRIORITY],
            ],
            KernelEvents::RESPONSE => ['commitTransaction', 10],
            KernelEvents::EXCEPTION => ['rollbackTransaction', 11],
        ];
    }

    /**
     * @throws Exception
     */
    public function startTransaction(KernelEvent $event): void {
        if (HttpKernelInterface::MAIN_REQUEST != $event->getRequestType()) {
            return;
        }
        if (!$this->transactionLevelStack->isEmpty()) {
            throw new \RuntimeException('startTransaction called more than once');
        }
        $this->entityManager->getConnection()->beginTransaction();
        $this->transactionLevelStack->push((object) [
            'level' => $this->entityManager->getConnection()->getTransactionNestingLevel(),
            'rollbacked' => false,
        ]);
    }

    /**
     * Symfony's IdleConnection listener (DoctrineBundle idle_connection_ttl, default
     * 600 s) closes a connection that was idle for too long. In FrankenPHP worker mode
     * this happens on the first request after an idle period, after startTransaction
     * already ran, and closing drops the transaction (nesting level 0). No query has run
     * yet at this point, so simply start the transaction again on the new connection.
     *
     * @throws Exception
     */
    public function resumeTransactionAfterIdleClose(KernelEvent $event): void {
        if (HttpKernelInterface::MAIN_REQUEST != $event->getRequestType()) {
            return;
        }
        if ($this->transactionLevelStack->isEmpty()) {
            return;
        }
        $connection = $this->entityManager->getConnection();
        if ($connection->isTransactionActive()) {
            return;
        }
        $connection->beginTransaction();
        $transactionLevel = (object) $this->transactionLevelStack->top();
        $transactionLevel->level = $connection->getTransactionNestingLevel();
    }

    /**
     * @throws Exception
     */
    public function commitTransaction(KernelEvent $event): void {
        if (HttpKernelInterface::MAIN_REQUEST != $event->getRequestType()) {
            return;
        }
        if ($this->transactionLevelStack->isEmpty()) {
            throw new \RuntimeException('Trying to commit a transaction, when no transaction was started.');
        }

        $transactionLevel = $this->transactionLevelStack->top();
        if (!$transactionLevel->rollbacked) {
            $this->validateTransactionNestingLevel();
            $this->entityManager->getConnection()->commit();
        }

        $this->transactionLevelStack->pop();
    }

    /**
     * @throws Exception
     */
    public function rollbackTransaction(ExceptionEvent $event): void {
        if (in_array($event->getRequest()->getMethod(), ['OPTIONS', 'GET'], true)) {
            return;
        }

        try {
            if ($this->transactionLevelStack->isEmpty()) {
                throw new \RuntimeException('Trying to rollback a transaction, when no transaction was started.');
            }

            $this->validateTransactionNestingLevel();
            $transactionLevel = (object) $this->transactionLevelStack->top();
            $transactionLevel->rollbacked = true;
        } finally {
            try {
                $this->entityManager->getConnection()->rollBack();
            } catch (\Exception $e) {
                $this->logger->error(
                    'Rolling back the transaction failed, reason for rolling back the transaction:',
                    [$event->getThrowable()]
                );

                throw $e;
            } finally {
                $this->entityManager->clear();
            }
        }
    }

    /**
     * Called between requests when the kernel is reused (FrankenPHP worker mode).
     * If a request ended without reaching commitTransaction (e.g. the commit itself
     * threw), drop its stack entry and roll back its transaction, so the next request
     * on this worker starts clean instead of failing with "called more than once".
     */
    public function reset(): void {
        if ($this->transactionLevelStack->isEmpty()) {
            return;
        }
        while (!$this->transactionLevelStack->isEmpty()) {
            $this->transactionLevelStack->pop();
        }

        $connection = $this->entityManager->getConnection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
    }

    private function validateTransactionNestingLevel(): void {
        $currentTransactionNestingLevel = $this->entityManager->getConnection()->getTransactionNestingLevel();
        $expectedTransactionNestingLevel = $this->transactionLevelStack->top()->level;
        if ($currentTransactionNestingLevel !== $expectedTransactionNestingLevel) {
            throw new \RuntimeException(
                "Transaction starts and ends were not symmetric when ending a transaction, 
                expected nesting level {$expectedTransactionNestingLevel},
                was {$currentTransactionNestingLevel}"
            );
        }
    }
}
