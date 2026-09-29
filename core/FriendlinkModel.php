<?php
/**
 * 友情链接模型（核心自带功能）
 *
 * 数据表：{prefix}friendlinks
 *
 * 说明：友情链接自 v2 起并入核心程序自带功能，不再是插件。
 * 后台管理页为 admin/friendlinks.php；前台展示由「模块系统」的
 * friendlink 模块类型负责（站长在「模块管理」建模块，主题用
 * module('标识') 调用），不再依赖任何插件。
 */
class FriendlinkModel
{
    private function table(): string
    {
        return Database::table('friendlinks');
    }

    /**
     * 获取已启用的友链列表（前台展示用）
     * @param int $limit 最大返回数量
     */
    public function getActiveLinks(int $limit = 50): array
    {
        $tbl = $this->table();
        $limit = max(1, min(500, $limit));
        try {
            $rows = Database::query(
                "SELECT id, name, url, css_class, icon, sort_order FROM {$tbl}
                 WHERE status = 1
                 ORDER BY sort_order ASC, id ASC
                 LIMIT {$limit}"
            );
        } catch (Throwable $e) {
            return [];
        }
        return is_array($rows) ? $rows : [];
    }

    /** 获取全部友链（后台管理用） */
    public function getAllLinks(): array
    {
        $tbl = $this->table();
        try {
            $rows = Database::query(
                "SELECT id, name, url, css_class, icon, sort_order, status, created_at
                 FROM {$tbl}
                 ORDER BY sort_order ASC, id ASC"
            );
        } catch (Throwable $e) {
            return [];
        }
        return is_array($rows) ? $rows : [];
    }

    /** 获取单条友链 */
    public function getById(int $id): ?array
    {
        $tbl = $this->table();
        try {
            return Database::queryOne("SELECT * FROM {$tbl} WHERE id = ?", [$id]);
        } catch (Throwable $e) {
            return null;
        }
    }

    /** 创建友链 */
    public function create(array $data): int
    {
        $tbl = $this->table();
        return Database::insert(
            "INSERT INTO {$tbl} (name, url, css_class, icon, sort_order, status)
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                (string)($data['name'] ?? ''),
                (string)($data['url'] ?? ''),
                (string)($data['css_class'] ?? ''),
                (string)($data['icon'] ?? ''),
                (int)($data['sort_order'] ?? 0),
                isset($data['status']) ? (int)$data['status'] : 1,
            ]
        );
    }

    /** 更新友链 */
    public function update(int $id, array $data): bool
    {
        $tbl = $this->table();
        return Database::execute(
            "UPDATE {$tbl} SET name = ?, url = ?, css_class = ?, icon = ?, sort_order = ?, status = ?
             WHERE id = ?",
            [
                (string)($data['name'] ?? ''),
                (string)($data['url'] ?? ''),
                (string)($data['css_class'] ?? ''),
                (string)($data['icon'] ?? ''),
                (int)($data['sort_order'] ?? 0),
                isset($data['status']) ? (int)$data['status'] : 1,
                $id,
            ]
        ) >= 0;
    }

    /** 删除友链 */
    public function delete(int $id): bool
    {
        $tbl = $this->table();
        return Database::execute("DELETE FROM {$tbl} WHERE id = ?", [$id]) > 0;
    }

    /** 设置显示状态 */
    public function setStatus(int $id, int $status): bool
    {
        $tbl = $this->table();
        return Database::execute(
            "UPDATE {$tbl} SET status = ? WHERE id = ?",
            [$status === 1 ? 1 : 0, $id]
        ) >= 0;
    }

    /** 统计数量 */
    public function count(): int
    {
        $tbl = $this->table();
        try {
            return (int)Database::scalar("SELECT COUNT(*) FROM {$tbl}");
        } catch (Throwable $e) {
            return 0;
        }
    }
}
