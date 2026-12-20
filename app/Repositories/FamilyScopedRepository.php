<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Db;
use App\Core\FamilyContext;

/**
 * Base obligatòria per a les taules de família. Totes les operacions:
 *  - exigeixen una família activa (FamilyContext);
 *  - filtren sempre per `family_id` de la família activa;
 *  - forcen `family_id` en inserir i ignoren el que vingui del formulari;
 *  - només admeten les columnes declarades a $columns.
 * Un id d'una altra família es comporta com si no existís (els controladors retornen 404).
 */
abstract class FamilyScopedRepository
{
    /** Nom de la taula (ha de ser a FamilyTables::ALL). */
    protected string $table = '';
    /** @var list<string> Columnes que es poden escriure i filtrar (sense id ni family_id). */
    protected array $columns = [];
    protected string $orderBy = 'id';

    final protected function familyId(): int
    {
        return FamilyContext::require()->familyId;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return Db::first("SELECT * FROM `{$this->table}` WHERE id = ? AND family_id = ?", [$id, $this->familyId()]);
    }

    /**
     * @param array<string, scalar|null> $where Igualtats sobre columnes declarades
     * @return list<array<string, mixed>>
     */
    public function findBy(array $where = []): array
    {
        [$sql, $params] = $this->whereClause($where);
        return Db::all("SELECT * FROM `{$this->table}` WHERE {$sql} ORDER BY {$this->orderBy}", $params);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->findBy();
    }

    /** @param array<string, scalar|null> $where */
    public function count(array $where = []): int
    {
        [$sql, $params] = $this->whereClause($where);
        return (int) (Db::first("SELECT COUNT(*) AS n FROM `{$this->table}` WHERE {$sql}", $params)['n'] ?? 0);
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $data = $this->filter($data);
        $data['family_id'] = $this->familyId();
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $this->table,
            implode(', ', array_map(fn (string $c): string => "`{$c}`", $cols)),
            implode(', ', array_fill(0, count($cols), '?'))
        );
        Db::query($sql, array_values($data));
        return (int) Db::connection()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     * @return bool Cert si el registre existia a la família activa.
     */
    public function update(int $id, array $data): bool
    {
        $data = $this->filter($data);
        if ($data === []) {
            return $this->find($id) !== null;
        }
        $set = implode(', ', array_map(fn (string $c): string => "`{$c}` = ?", array_keys($data)));
        $stmt = Db::query(
            "UPDATE `{$this->table}` SET {$set} WHERE id = ? AND family_id = ?",
            array_merge(array_values($data), [$id, $this->familyId()])
        );
        return $stmt->rowCount() > 0 || $this->find($id) !== null;
    }

    public function delete(int $id): bool
    {
        return Db::query("DELETE FROM `{$this->table}` WHERE id = ? AND family_id = ?", [$id, $this->familyId()])->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function filter(array $data): array
    {
        $data = array_intersect_key($data, array_flip($this->columns));
        foreach ($data as $col => $value) {
            // PDO envia els paràmetres com a text: normalitzem booleans i llistes.
            if (is_bool($value)) {
                $data[$col] = (int) $value;
            } elseif (is_array($value)) {
                // Llistes (claus numèriques) es reindexen; els objectes es mantenen.
                $isList = array_filter(array_keys($value), 'is_string') === [];
                $data[$col] = json_encode($isList ? array_values($value) : $value, JSON_UNESCAPED_UNICODE);
            }
        }
        return $data;
    }

    /**
     * @param array<string, scalar|null> $where
     * @return array{0: string, 1: list<mixed>}
     */
    private function whereClause(array $where): array
    {
        $parts = ['family_id = ?'];
        $params = [$this->familyId()];
        foreach ($where as $col => $value) {
            if (!in_array($col, $this->columns, true)) {
                throw new \InvalidArgumentException("Columna no permesa: {$col}");
            }
            if ($value === null) {
                $parts[] = "`{$col}` IS NULL";
            } else {
                $parts[] = "`{$col}` = ?";
                $params[] = $value;
            }
        }
        return [implode(' AND ', $parts), $params];
    }
}
