<?php

declare(strict_types=1);

namespace PORM\Drivers\Firebird;

use Nette\NotImplementedException;
use PDO;
use PDOException;
use PORM\Exceptions\ConnectionException;
use PORM\Exceptions\ConstraintViolationException;
use PORM\Exceptions\DriverException;
use PORM\Drivers\IDriver;
use PORM\Exceptions\ForeignKeyConstraintViolationException;
use PORM\Exceptions\QueryException;
use PORM\Exceptions\UniqueConstraintViolationException;
use PORM\SQL\ResultSet;


class Driver implements IDriver {

    public const array DEFAULTS = [
        'database' => null,
        'username' => null,
        'password' => null,
        'charset' => 'UTF-8',
        'buffers' => 0,
        'lazy' => true,
    ];


    /** @var array */
    private array $options;

    private ?PDO $connection = null;
    private int $transactionDepth = 0;

    private ?int $affectedRows;

    public function __construct(array $options) {
        $this->options = $options + static::DEFAULTS;

        if(empty($this->options['lazy'])) try{
            $this->connect();
        } catch (ConnectionException $e){}
    }

    public function isConnected(): bool {
        return $this->connection instanceof PDO;
    }

    /**
     * @throws ConnectionException
     */
    public function connect(): void {
        if(!$this->connection) {
            try {
                $this->connection = new PDO(
                    "firebird:dbname={$this->options['database']};charset={$this->options['charset']}",
                    $this->options['username'],
                    $this->options['password'],
//                $this->options['buffers']
                );
            } catch(PDOException $e) {
                throw new ConnectionException($e->getMessage(), $e->getCode());
            }
        }
    }

    public function disconnect(): void {
        $this->connection = null;
    }

    public function getLastGeneratedValue(string $name): int {
        throw new NotImplementedException("getLastGeneratedValue() not implemented yet");
//        return (int)fbird_gen_id($name, 0, $this->connection);
    }


    /**
     * @throws ConnectionException
     * @throws QueryException
     */
    public function query(string $query, ?array $parameters = null): ?ResultSet {
        $this->connect();

        $stmt = null;
        if(empty($parameters)) {
            $stmt = $this->connection->query($query, PDO::FETCH_ASSOC);
        } else {
            $stmt = $this->connection->prepare($query);

            if($stmt === false) {
                throw $this->createQueryException($query, $parameters);
            }

            $stmt->execute($parameters);
        }

        if($stmt === false) {
            throw $this->createQueryException($query, $parameters);
        } else {
            $this->affectedRows = $stmt->rowCount();
            return new ResultSet($this, $stmt);
        }
    }

    public function getAffectedRows(?\PDOStatement $resource = null): int {
        if($resource) return $resource->rowCount();
        else return $this->affectedRows ?? 0;
    }

    /**
     * @throws DriverException
     */
    public function fetchRow(\PDOStatement $resource): ?array {
        $result = $resource->fetch(PDO::FETCH_ASSOC);

        // TODO: FIX RETRIEVAL OF NOTHING
//        if($result === false) {
//            throw new DriverException($this->connection->errorInfo()[2], $this->connection->errorInfo()[1]);
//        }

        return $result ?: null;
    }

    public function freeResult(\PDOStatement $resource): void {
        $resource = null;
    }


    public function inTransaction(): bool {
        return $this->connection->inTransaction();
    }

    /**
     * @throws ConnectionException
     * @throws QueryException
     */
    public function beginTransaction(): void {
        $this->connect();

        if($this->inTransaction()) {
            $this->query(sprintf('SAVEPOINT PORM_%d', $this->transactionDepth));
        } else {
            $this->connection->beginTransaction();
        }

        $this->transactionDepth++;
    }

    /**
     * @throws DriverException
     */
    public function commit(): void {
        if(!$this->inTransaction()) {
            throw new DriverException("No active transaction to commit");
        } else if(--$this->transactionDepth === 0) {
            if(!$this->connection->commit()) {
                throw new DriverException("Unable to commit transaction");
            }
        }
    }

    /**
     * @throws DriverException
     * @throws ConnectionException
     * @throws QueryException
     */
    public function rollback(): void {
        if(!$this->inTransaction()) {
            throw new DriverException("No active transaction to roll back");
        } else if($this->transactionDepth > 1) {
            $this->query(sprintf('ROLLBACK TO SAVEPOINT PORM_%d', --$this->transactionDepth));
        } else {
            if(!$this->connection->rollBack()) {
                throw new DriverException("Unable to roll back transaction");
            }

            $this->transactionDepth = 0;
        }
    }


    private function createQueryException(string $query, ?array $parameters = null): QueryException {
        $msg = $this->connection->errorInfo()[2];
        $code = $this->connection->errorInfo()[1] ?: -1;

        if(!$msg) {
            if($err = error_get_last()) {
                error_clear_last();
                $msg = $err['message'];
            } else {
                $msg = 'Unknown Firebird error';
            }
        }

        if(preg_match('~violation of (.+?) constraint~i', $msg, $m)) {
            $class = lcfirst($m[1]) === 'f' ? ForeignKeyConstraintViolationException::class : UniqueConstraintViolationException::class;
        } else if(preg_match('~validation error for column~i', $msg)) {
            $class = ConstraintViolationException::class;
        } else {
            $class = QueryException::class;
        }

        return new $class($msg, $code, $query, $parameters);
    }

}
