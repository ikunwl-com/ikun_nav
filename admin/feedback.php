<?php
/**
 * 后台反馈管理（site_feedback 表）
 *
 * 前台由 POST /api/feedback 写入（api/index.php 的 api_feedback），
 * 本页负责：查看全部、按状态/类型/站点筛选、标记已处理/忽略、删除、批量处理。
 *
 * 两条硬规矩（照抄 admin/review.php 的既有做法）：
 *   1. POST 一律 PRG：处理完 redirect 回列表并带 ?msg=，避免刷新重复提交
 *   2. 行内操作按钮用 form="fbAct{id}" 关联到表格外的独立表单 —— HTML 不允许 form 嵌套，
 *      套在批量表单里会被浏览器丢弃，那样提交的是批量表单（表现就是「点通过，结果删了最后一条」）
 */
require_once __DIR__ . '/bootstrap.php';
$currentPage = 'feedback';

$siteModel  = new SiteModel();
$msg        = $_GET['msg'] ?? '';
$view       = $_GET['view'] ?? 'list';
$statusAllow = ['pending', 'resolved', 'ignored'];

// ========== POST 操作 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect('/admin/feedback.php?msg=csrf');
    }

    $action      = (string)($_POST['action'] ?? '');
    $batchAction = (string)($_POST['batch_action'] ?? '');
    $id          = Security::int($_POST['id'] ?? 0);

    // 单条操作
    if ($action !== '' && $id > 0) {
        if ($action === 'status') {
            $st = Security::enum($_POST['status'] ?? '', $statusAllow, 'pending');
            $siteModel->updateFeedbackStatus([$id], $st);
            redirect('/admin/feedback.php?msg=updated');
        } elseif ($action === 'delete') {
            $siteModel->deleteFeedback([$id]);
            redirect('/admin/feedback.php?msg=deleted');
        }
    }

    // 批量操作（checkbox name="ids[]" 直接是数组）
    $ids = $_POST['ids'] ?? [];
    if (!empty($ids) && $batchAction !== '') {
        if ($batchAction === 'delete') {
            $siteModel->deleteFeedback((array)$ids);
        } else {
            $st = Security::enum($batchAction, $statusAllow, 'pending');
            $siteModel->updateFeedbackStatus((array)$ids, $st);
        }
        redirect('/admin/feedback.php?msg=batch');
    }
}

// ========== 筛选条件 ==========
$filters = [
    'status' => Security::enum($_GET['status'] ?? '', $statusAllow, ''),
    'type'   => Security::enum($_GET['type'] ?? '', array_keys(SiteModel::FEEDBACK_TYPES), ''),
    'site'   => Security::cleanString($_GET['site'] ?? '', 100),
];

// 分页链接要带上当前筛选，否则翻页后筛选条件丢失
$keepQuery = array_filter($filters, function ($v) { return $v !== ''; });

// ========== 列表数据 ==========
$perPage    = 20;
$total      = $siteModel->getFeedbackCount($filters);
$totalPages = max(1, (int)ceil($total / $perPage));
$page       = min(max(1, Security::int($_GET['page'] ?? 1)), $totalPages);
$list       = $siteModel->getFeedbackList($filters, $page, $perPage);
$stats      = $siteModel->getFeedbackStats();
$csrfToken  = $_SESSION['csrf_token'] ?? '';

// ========== 详情视图 ==========
$detail      = null;
$siteHistory = [];
if ($view === 'detail') {
    $detail = $siteModel->getFeedbackById(Security::int($_GET['id'] ?? 0));
    if ($detail && (int)$detail['site_id'] > 0) {
        $siteHistory = $siteModel->getFeedbackBySite((int)$detail['site_id'], 20);
    }
}

function feedbackMsg(string $key): string
{
    $msgs = [
        'updated' => '状态已更新',
        'deleted' => '反馈已删除',
        'batch'   => '批量操作完成',
        'csrf'    => 'CSRF验证失败，请重试',
    ];
    return $msgs[$key] ?? '';
}

adminHeader('反馈管理');
if ($msg) { adminAlert(feedbackMsg($msg), $msg === 'csrf' ? 'error' : 'success'); }
?>

<!-- 统计卡片 -->
<div class="stat-grid">
  <div class="stat-card">
    <div class="stat-icon icon-bg-blue"><i class="ti ti-messages"></i></div>
    <div class="stat-info">
      <div class="stat-value"><?= formatNumber((int)$stats['total']) ?></div>
      <div class="stat-label">反馈总数</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon icon-f96a"><i class="ti ti-clock-pause"></i></div>
    <div class="stat-info">
      <div class="stat-value"><?= formatNumber((int)$stats['pending']) ?></div>
      <div class="stat-label">待处理</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon icon-a994"><i class="ti ti-circle-check"></i></div>
    <div class="stat-info">
      <div class="stat-value"><?= formatNumber((int)$stats['resolved']) ?></div>
      <div class="stat-label">已处理</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon icon-262f"><i class="ti ti-eye-off"></i></div>
    <div class="stat-info">
      <div class="stat-value"><?= formatNumber((int)$stats['ignored']) ?></div>
      <div class="stat-label">已忽略</div>
    </div>
  </div>
</div>

<?php if ($view === 'detail'): ?>
<!-- ===== 详情视图 ===== -->
<div class="card">
  <div class="card-header">
    <span class="card-title">反馈详情 #<?= (int)($detail['id'] ?? 0) ?></span>
    <a href="/admin/feedback.php" class="btn btn-secondary"><i class="ti ti-arrow-left"></i> 返回列表</a>
  </div>

  <?php if (!$detail): ?>
  <div class="empty-state"><div class="icon"><i class="ti ti-mood-sad"></i></div><p>反馈不存在或已被删除</p></div>
  <?php else: ?>
  <div style="padding:20px;">
    <table class="data-table">
      <tbody>
        <tr>
          <th width="120">反馈站点</th>
          <td>
            <?php if ((int)$detail['site_id'] > 0): ?>
            <a href="/admin/sites.php?action=edit&id=<?= (int)$detail['site_id'] ?>">
              <?= Security::e($detail['site_name'] ?? '（站点已删除）') ?>
            </a>
            <span class="text-sm-dim">（ID <?= (int)$detail['site_id'] ?>）</span>
            <?php else: ?>
            <span class="text-sm-dim">未关联站点</span>
            <?php endif; ?>
          </td>
        </tr>
        <tr>
          <th>类型</th>
          <td><span class="badge badge-info"><?= Security::e(SiteModel::FEEDBACK_TYPES[$detail['type']] ?? $detail['type']) ?></span></td>
        </tr>
        <tr>
          <th>状态</th>
          <td>
            <?php
              $stKey = (string)$detail['status'];
              $stCls = ['pending' => 'badge-warning', 'resolved' => 'badge-success', 'ignored' => 'badge-secondary'][$stKey] ?? 'badge-secondary';
            ?>
            <span class="badge <?= $stCls ?>"><?= Security::e(SiteModel::FEEDBACK_STATUS[$stKey] ?? $stKey) ?></span>
          </td>
        </tr>
        <tr>
          <th>反馈内容</th>
          <td style="white-space:pre-wrap;line-height:1.7;"><?= Security::e($detail['content']) ?></td>
        </tr>
        <tr>
          <th>联系邮箱</th>
          <td>
            <?= empty($detail['email'])
                ? '<span class="text-sm-dim">未填写</span>'
                : '<a href="mailto:' . Security::eAttr($detail['email']) . '">' . Security::e($detail['email']) . '</a>' ?>
          </td>
        </tr>
        <tr>
          <th>提交 IP</th>
          <td class="text-sm-dim"><?= Security::e($detail['ip']) ?></td>
        </tr>
        <tr>
          <th>提交时间</th>
          <td class="text-sm-dim"><?= Security::e(formatDate($detail['created_at'])) ?></td>
        </tr>
      </tbody>
    </table>

    <div class="batch-actions">
      <form method="POST" style="display:inline" onsubmit="return confirm('标记为已处理？')">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($csrfToken) ?>">
        <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
        <input type="hidden" name="action" value="status">
        <input type="hidden" name="status" value="resolved">
        <button type="submit" class="btn btn-success"><i class="ti ti-check"></i> 标记已处理</button>
      </form>
      <form method="POST" style="display:inline" onsubmit="return confirm('标记为已忽略？')">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($csrfToken) ?>">
        <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
        <input type="hidden" name="action" value="status">
        <input type="hidden" name="status" value="ignored">
        <button type="submit" class="btn btn-warning"><i class="ti ti-eye-off"></i> 标记已忽略</button>
      </form>
      <form method="POST" style="display:inline" onsubmit="return confirm('确定删除这条反馈？删除后不可恢复')">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($csrfToken) ?>">
        <input type="hidden" name="id" value="<?= (int)$detail['id'] ?>">
        <input type="hidden" name="action" value="delete">
        <button type="submit" class="btn btn-danger"><i class="ti ti-trash"></i> 删除</button>
      </form>
    </div>
  </div>

  <?php if (!empty($siteHistory)): ?>
  <div style="padding:0 20px 20px;">
    <div class="card-title" style="margin-bottom:10px;">该站点的历史反馈（<?= count($siteHistory) ?>）</div>
    <table class="data-table">
      <thead>
        <tr><th width="60">ID</th><th>类型</th><th>内容</th><th>状态</th><th>时间</th><th>操作</th></tr>
      </thead>
      <tbody>
        <?php foreach ($siteHistory as $h): ?>
        <tr>
          <td><?= (int)$h['id'] ?></td>
          <td><?= Security::e(SiteModel::FEEDBACK_TYPES[$h['type']] ?? $h['type']) ?></td>
          <td><?= Security::e(mb_substr($h['content'], 0, 50)) ?></td>
          <td><?= Security::e(SiteModel::FEEDBACK_STATUS[$h['status']] ?? $h['status']) ?></td>
          <td class="text-sm-dim"><?= Security::e(formatDate($h['created_at'])) ?></td>
          <td><a class="btn btn-sm btn-secondary" href="/admin/feedback.php?view=detail&id=<?= (int)$h['id'] ?>">查看</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<?php else: ?>
<!-- ===== 列表视图 ===== -->
<div class="card">
  <div class="card-header">
    <span class="card-title">站点反馈 (<?= (int)$total ?>)</span>
    <span class="text-sm-dim">
      类型分布：
      <?php foreach (SiteModel::FEEDBACK_TYPES as $tk => $tl): ?>
      <span class="badge badge-secondary"><?= Security::e($tl) ?> <?= (int)($stats['by_type'][$tk] ?? 0) ?></span>
      <?php endforeach; ?>
    </span>
  </div>

  <!-- 筛选栏 -->
  <form method="GET" class="search-bar">
    <input type="text" class="form-input" name="site" value="<?= Security::eAttr($filters['site']) ?>"
           placeholder="搜索站点名 / 站点ID / 反馈内容">
    <select class="form-select" name="type">
      <option value="">全部类型</option>
      <?php foreach (SiteModel::FEEDBACK_TYPES as $tk => $tl): ?>
      <option value="<?= Security::eAttr($tk) ?>" <?= $filters['type'] === $tk ? 'selected' : '' ?>><?= Security::e($tl) ?></option>
      <?php endforeach; ?>
    </select>
    <select class="form-select" name="status">
      <option value="">全部状态</option>
      <?php foreach (SiteModel::FEEDBACK_STATUS as $sk => $sl): ?>
      <option value="<?= Security::eAttr($sk) ?>" <?= $filters['status'] === $sk ? 'selected' : '' ?>><?= Security::e($sl) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-primary"><i class="ti ti-search"></i> 筛选</button>
    <?php if ($keepQuery): ?>
    <a href="/admin/feedback.php" class="btn btn-reset"><i class="ti ti-x"></i> 重置</a>
    <?php endif; ?>
  </form>

  <?php if (empty($list)): ?>
  <div class="empty-state"><div class="icon"><i class="ti ti-messages"></i></div><p>暂无反馈</p></div>
  <?php else: ?>

  <form method="POST" onsubmit="return confirm('确定执行批量操作？')">
    <input type="hidden" name="csrf_token" value="<?= Security::eAttr($csrfToken) ?>">

    <table class="data-table">
      <thead>
        <tr>
          <th width="30"><input type="checkbox" onclick="var el=this;document.querySelectorAll('.row-check').forEach(function(c){c.checked=el.checked})"></th>
          <th width="60">ID</th>
          <th>站点</th>
          <th>类型</th>
          <th>反馈内容</th>
          <th>联系邮箱</th>
          <th>IP</th>
          <th>状态</th>
          <th>时间</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($list as $r):
          $stKey = (string)$r['status'];
          $stCls = ['pending' => 'badge-warning', 'resolved' => 'badge-success', 'ignored' => 'badge-secondary'][$stKey] ?? 'badge-secondary';
        ?>
        <tr>
          <td><input type="checkbox" class="row-check" name="ids[]" value="<?= (int)$r['id'] ?>"></td>
          <td class="text-sm-dim"><?= (int)$r['id'] ?></td>
          <td>
            <?php if ((int)$r['site_id'] > 0): ?>
            <a href="/admin/sites.php?action=edit&id=<?= (int)$r['site_id'] ?>">
              <?= Security::e($r['site_name'] ?? '（站点已删除）') ?>
            </a>
            <?php else: ?>
            <span class="text-sm-dim">未关联站点</span>
            <?php endif; ?>
          </td>
          <td><span class="badge badge-info"><?= Security::e(SiteModel::FEEDBACK_TYPES[$r['type']] ?? $r['type']) ?></span></td>
          <td>
            <div><?= Security::e(mb_substr($r['content'], 0, 60)) ?><?= mb_strlen($r['content']) > 60 ? '…' : '' ?></div>
            <a class="text-sm-dim" href="/admin/feedback.php?view=detail&id=<?= (int)$r['id'] ?>">查看完整内容</a>
          </td>
          <td class="text-sm-dim">
            <?= empty($r['email']) ? '<span style="color:#b9c0c9;">未填写</span>'
                : '<a href="mailto:' . Security::eAttr($r['email']) . '">' . Security::e($r['email']) . '</a>' ?>
          </td>
          <td class="text-sm-dim"><?= Security::e($r['ip']) ?></td>
          <td><span class="badge <?= $stCls ?>"><?= Security::e(SiteModel::FEEDBACK_STATUS[$stKey] ?? $stKey) ?></span></td>
          <td class="text-sm-dim"><?= Security::e(formatDate($r['created_at'])) ?></td>
          <td class="actions">
            <?php /* 行内按钮用 form="..." 关联到表格外的独立表单（见表格下方）。
               目标状态由按钮自己的 name/value 提供（status=resolved / ignored），
               不依赖 JS 改隐藏域 —— 禁用 JS 的浏览器也能正常工作。 */ ?>
            <button type="submit" form="fbAct<?= (int)$r['id'] ?>" name="status" value="resolved"
                    onclick="return confirm('标记为已处理？')"
                    class="btn btn-sm btn-success" title="标记已处理"><i class="ti ti-check"></i></button>
            <button type="submit" form="fbAct<?= (int)$r['id'] ?>" name="status" value="ignored"
                    onclick="return confirm('标记为已忽略？')"
                    class="btn btn-sm btn-warning" title="标记已忽略"><i class="ti ti-eye-off"></i></button>
            <a href="/admin/feedback.php?view=detail&id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-secondary" title="详情"><i class="ti ti-file-text"></i></a>
            <button type="submit" form="fbDel<?= (int)$r['id'] ?>" name="action" value="delete"
                    class="btn btn-sm btn-danger" title="删除" onclick="return confirm('确定删除这条反馈？删除后不可恢复')"><i class="ti ti-trash"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="batch-actions">
      <button type="submit" name="batch_action" value="resolved" class="btn btn-success"><i class="ti ti-checks"></i> 批量已处理</button>
      <button type="submit" name="batch_action" value="ignored" class="btn btn-warning"><i class="ti ti-eye-off"></i> 批量已忽略</button>
      <button type="submit" name="batch_action" value="delete" class="btn btn-danger"><i class="ti ti-trash"></i> 批量删除</button>
    </div>
  </form>

  <?php /* 行内操作表单：必须放在批量表单**外面**（HTML 不允许 form 嵌套）。
     改状态与删除各一个：删除要单独的 action=delete，不能和 status 共用一个表单。 */ ?>
  <?php foreach ($list as $r): ?>
  <form id="fbAct<?= (int)$r['id'] ?>" method="POST" style="display:none">
    <input type="hidden" name="csrf_token" value="<?= Security::eAttr($csrfToken) ?>">
    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
    <input type="hidden" name="action" value="status">
  </form>
  <form id="fbDel<?= (int)$r['id'] ?>" method="POST" style="display:none">
    <input type="hidden" name="csrf_token" value="<?= Security::eAttr($csrfToken) ?>">
    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
    <input type="hidden" name="action" value="delete">
  </form>
  <?php endforeach; ?>

  <?php endif; ?>

  <!-- 分页 -->
  <?php if ($totalPages > 1): ?>
  <div class="pagination">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
      <?php if ($i == $page): ?>
      <span class="current"><?= $i ?></span>
      <?php else: ?>
      <a href="/admin/feedback.php?<?= http_build_query(array_merge($keepQuery, ['page' => $i])) ?>"><?= $i ?></a>
      <?php endif; ?>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php adminFooter(); ?>
