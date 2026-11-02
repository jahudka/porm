<?php

declare(strict_types=1);

namespace PORM\SQL;


class Event {

    private ?float $startTime = null;
    private ?float $endTime = null;

    private ?int $affectedRows = null;

    public ResultSet $resultSet {
        set(ResultSet $value) => $this->resultSet = $value;
    }


    public $file;
    public $line;


    public function __construct(
        private readonly string $query,
        public readonly ?array $parameters = null
    ) {
    }


    public function start() : void {
        $this->startTime = microtime(true);
    }

    public function end() : void {
        $this->endTime = microtime(true);
    }

    public function setAffectedRows(int $affectedRows) : void {
        $this->affectedRows = $affectedRows;
    }


    public function getQuery() : string {
        return $this->query;
    }

    public function hasParameters() : bool {
        return !empty($this->parameters);
    }

    public function getDuration() : ?float {
        $queryDuration = isset($this->startTime, $this->endTime) ? $this->endTime - $this->startTime : null;
        $fetchDuration = $this->resultSet?->getFetchDuration();
        return isset($queryDuration) || isset($fetchDuration) ? ($queryDuration ?? 0) + ($fetchDuration ?? 0) : null;
    }

    public function getAffectedRows() : ?int {
        return $this->affectedRows;
    }

    public function getFetchedRows() : ?int {
        return $this->resultSet->fetchedRows;
    }
}
