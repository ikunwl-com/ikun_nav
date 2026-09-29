<?php
/**
 * 黑名单模型
 * 管理 IP 和域名黑名单，用于拦截自动收录和自动加入联盟
 */

class BlacklistModel
{
    /**
     * 获取所有黑名单记录
     */
    public function getAll(string $type = '', string $search = '', int $page = 1, int $perPage = 20): array
    {
        $tbl = Database::table('blacklist');
        $where = ['1=1'];
        $params = [];

        if ($type !== '' && in_array($type, ['ip', 'domain'])) {
            $where[] = "type = ?";
            $params[] = $type;
        }

        if ($search !== '') {
            $where[] = "(value LIKE ? OR remark LIKE ?)";
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }

        $whereSql = implode(' AND ', $where);

        // 总数
        $total = (int)Database::scalar(
            "SELECT COUNT(*) FROM {$tbl} WHERE {$whereSql}",
            $params
        );

        // 分页数据
        $offset = ($page - 1) * $perPage;
        $items = Database::query(
            "SELECT * FROM {$tbl} WHERE {$whereSql} ORDER BY created_at DESC LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => (int)ceil($total / $perPage),
        ];
    }

    /**
     * 统一收录闸门：所有「自动/手工收录」入口都应该先过这一道
     *
     * 三道规则一次判完，避免各处各写一遍（历史上虫洞、友链自动收录各抄了一份，
     * 而「提交收录」干脆漏掉了 —— 黑名单等于形同虚设）：
     *   ① 全局 IP 屏蔽开启时，纯 IP 地址的来源一律拒绝；
     *   ② 来源 IP 在黑名单中 → 拒绝；
     *   ③ 来源域名在黑名单中（含父域匹配）→ 拒绝。
     *
     * @param string $ip     客户端 IP（可空）
     * @param string $domain 来源域名，也接受完整 URL（内部自动提取域名）
     * @return array{blocked:bool, reason:string, message:string}
     */
    public static function screenRequest(string $ip = '', string $domain = ''): array
    {
        $domain = trim((string)$domain);
        if ($domain !== '') {
            $domain = Security::extractDomain($domain);
        }
        $ip = trim((string)$ip);

        // ① 全局 IP 屏蔽：开启后不接受纯 IP 形式的来源
        if ($domain !== '' && setting('block_all_ip', '0') === '1'
            && filter_var($domain, FILTER_VALIDATE_IP) !== false) {
            return [
                'blocked' => true,
                'reason'  => 'block_all_ip',
                'message' => '已开启全局 IP 屏蔽，不接受纯 IP 地址的收录',
            ];
        }

        $self = new self();

        // ② IP 黑名单
        if ($ip !== '' && $self->isIpBlocked($ip)) {
            return ['blocked' => true, 'reason' => 'ip', 'message' => '该 IP 已被加入黑名单'];
        }

        // ③ 域名黑名单（含父域匹配：屏蔽 example.com 即屏蔽 site.example.com）
        if ($domain !== '' && $self->isDomainBlocked($domain)) {
            return ['blocked' => true, 'reason' => 'domain', 'message' => '该域名已被加入黑名单'];
        }

        return ['blocked' => false, 'reason' => '', 'message' => ''];
    }

    /**
     * 检查 IP 是否在黑名单中
     */
    public function isIpBlocked(string $ip): bool
    {
        if (empty($ip)) return false;
        $tbl = Database::table('blacklist');
        $exists = Database::queryOne(
            "SELECT id FROM {$tbl} WHERE type = 'ip' AND value = ? AND status = 1 LIMIT 1",
            [$ip]
        );
        return $exists !== null;
    }

    /**
     * 检查域名是否在黑名单中（支持子域名匹配）
     */
    public function isDomainBlocked(string $domain): bool
    {
        if (empty($domain)) return false;

        $tbl = Database::table('blacklist');

        // 精确匹配
        $exact = Database::queryOne(
            "SELECT id FROM {$tbl} WHERE type = 'domain' AND value = ? AND status = 1 LIMIT 1",
            [$domain]
        );
        if ($exact) return true;

        // 子域名匹配：如屏蔽 ikunwl.com，则 site.ikunwl.com 也会被拦截
        $parts = explode('.', $domain);
        // 从最精确的子域名开始尝试，逐步缩短
        for ($i = 1; $i < count($parts); $i++) {
            $parentDomain = implode('.', array_slice($parts, $i));
            if (empty($parentDomain)) continue;

            $found = Database::queryOne(
                "SELECT id FROM {$tbl} WHERE type = 'domain' AND value = ? AND status = 1 LIMIT 1",
                [$parentDomain]
            );
            if ($found) return true;
        }

        return false;
    }

    /**
     * 检查 URL 是否在黑名单中（提取域名后检查）
     */
    public function isUrlBlocked(string $url): bool
    {
        $domain = Security::extractDomain($url);
        return $this->isDomainBlocked($domain);
    }

    /**
     * 根据来源信息综合检查是否被屏蔽
     * 同时检查 IP 和域名
     */
    public function isBlocked(string $ip = '', string $domain = ''): bool
    {
        if (!empty($ip) && $this->isIpBlocked($ip)) {
            return true;
        }
        if (!empty($domain) && $this->isDomainBlocked($domain)) {
            return true;
        }
        return false;
    }

    /**
     * 添加黑名单记录
     */
    public function add(string $type, string $value, string $remark = '', int $adminId = 0): int
    {
        $value = trim($value);
        if (empty($value)) return 0;

        // 域名统一小写
        if ($type === 'domain') {
            $value = strtolower($value);
            // 去除协议头和 www 前缀
            $value = preg_replace('/^https?:\/\//i', '', $value);
            $value = preg_replace('/^www\./i', '', $value);
            // 去除路径和端口
            $value = explode('/', $value)[0];
            $value = explode(':', $value)[0];
        }

        $tbl = Database::table('blacklist');

        // 检查是否已存在
        $exists = Database::queryOne(
            "SELECT id FROM {$tbl} WHERE type = ? AND value = ? LIMIT 1",
            [$type, $value]
        );
        if ($exists) {
            return -1; // 已存在
        }

        return Database::insert(
            "INSERT INTO {$tbl} (type, value, remark, created_by, created_at, status) VALUES (?, ?, ?, ?, NOW(), 1)",
            [$type, $value, $remark, $adminId]
        );
    }

    /**
     * 自动检测值类型：IP 或域名
     */
    public static function detectType(string $value): string
    {
        $value = trim($value);
        // 移除协议头和路径，只取 host 部分
        if (preg_match('/^(https?:\/\/)?([^\/\s:]+)/', $value, $m)) {
            $value = $m[2];
        }
        // 移除端口
        $value = preg_replace('/:\d+$/', '', $value);
        // 判断是否为 IP 地址（支持 IPv4）
        if (filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return 'ip';
        }
        return 'domain';
    }

    /**
     * 批量添加黑名单记录（自动识别类型）
     * 支持逗号、空格、换行分隔
     */
    public function addBatchAuto(string $input, string $remark = '', int $adminId = 0): array
    {
        $lines = preg_split('/[,\s\n\r]+/', $input, -1, PREG_SPLIT_NO_EMPTY);
        $added = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($lines as $value) {
            $value = trim($value);
            if (empty($value)) continue;

            $type = self::detectType($value);
            $result = $this->add($type, $value, $remark, $adminId);
            if ($result > 0) {
                $added++;
            } elseif ($result === -1) {
                $skipped++;
            } else {
                $failed++;
            }
        }

        return [
            'added' => $added,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    /**
     * 批量添加黑名单记录（指定类型）
     * 支持逗号、空格、换行分隔
     */
    public function addBatch(string $type, string $input, string $remark = '', int $adminId = 0): array
    {
        $lines = preg_split('/[,\s\n\r]+/', $input, -1, PREG_SPLIT_NO_EMPTY);
        $added = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($lines as $value) {
            $value = trim($value);
            if (empty($value)) continue;

            $result = $this->add($type, $value, $remark, $adminId);
            if ($result > 0) {
                $added++;
            } elseif ($result === -1) {
                $skipped++;
            } else {
                $failed++;
            }
        }

        return [
            'added' => $added,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    /**
     * 删除黑名单记录
     */
    public function delete(int $id): bool
    {
        $tbl = Database::table('blacklist');
        return Database::execute(
            "DELETE FROM {$tbl} WHERE id = ?",
            [$id]
        ) > 0;
    }

    /**
     * 批量删除
     */
    public function deleteBatch(array $ids): int
    {
        $ids = array_filter(array_map('intval', $ids));
        if (empty($ids)) return 0;

        $tbl = Database::table('blacklist');
        $in = implode(',', array_fill(0, count($ids), '?'));
        return Database::execute(
            "DELETE FROM {$tbl} WHERE id IN ({$in})",
            array_values($ids)
        );
    }

    /**
     * 获取统计信息
     */
    public function getStats(): array
    {
        $tbl = Database::table('blacklist');
        $ipCount = (int)Database::scalar("SELECT COUNT(*) FROM {$tbl} WHERE type = 'ip' AND status = 1");
        $domainCount = (int)Database::scalar("SELECT COUNT(*) FROM {$tbl} WHERE type = 'domain' AND status = 1");

        return [
            'ip_count' => $ipCount,
            'domain_count' => $domainCount,
            'total_count' => $ipCount + $domainCount,
        ];
    }
}
