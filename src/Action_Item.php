<?php

/**
 * -------------------------------------------------------------------------
 * ERM - Enterprise Risk Management plugin for GLPI
 * Copyright (C) 2026 daniellopez6
 * https://github.com/daniellopez6/glpi-plugin-erm
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Erm;

use CommonDBTM;
use CommonGLPI;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QueryExpression;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Erm\Api\ApiWriter;
use Log;
use Session;

/**
 * Link between a treatment action and the GLPI work that carries it out (a ticket or a project task).
 */
class Action_Item extends CommonDBTM
{
    public static string $rightname = Rights::TREATMENT;
    public bool $dohistory = false;

    public static function getTypeName($nb = 0)
    {
        return __('Associated work', 'erm');
    }

    /** @return list<class-string<CommonDBTM>> */
    public static function getLinkableItemtypes(): array
    {
        return [\Ticket::class, \ProjectTask::class];
    }

    /** Neutral label of a linked item for the history: type and id, never the title. */
    public static function label(string $itemtype, int $itemsId): string
    {
        return $itemtype::getTypeName(1) . ' #' . $itemsId;
    }

    /** One line in the history of an action. */
    public static function logOnAction(int $actionId, string $format, string $label): void
    {
        Log::history($actionId, Action::class, [0, '', sprintf($format, $label)], '', Log::HISTORY_LOG_SIMPLE_MESSAGE);
    }

    /** Set while a ticket is being created from an action: its link is the only one that may say so. */
    private static bool $creatingFromAction = false;

    /** The ticket created a moment ago from the action, which its creator may not be able to read afterwards. */
    private static ?int $createdTicketId = null;

    // ---- Rights: every check follows the action (and through it the visibility of its risk), denied by default ----

    public static function canView(): bool
    {
        return Action::canView();
    }

    public static function canCreate(): bool
    {
        return Action::canUpdate();
    }

    public static function canUpdate(): bool
    {
        return Action::canUpdate();
    }

    public static function canDelete(): bool
    {
        return Action::canUpdate();
    }

    public static function canPurge(): bool
    {
        return Action::canUpdate();
    }

    /** Linking or unlinking requires the right to update actions and to update this one. */
    public static function canEditAction(int $actionId): bool
    {
        $action = new Action();
        return Session::getLoginUserID() !== false && Action::canUpdate() && $action->getFromDB($actionId) && $action->canUpdateItem();
    }

    public function canViewItem(): bool
    {
        $action = new Action();
        return Session::getLoginUserID() !== false
            && $action->getFromDB((int) ($this->fields['plugin_erm_actions_id'] ?? 0)) && $action->canViewItem();
    }

    public function canCreateItem(): bool
    {
        return self::canEditAction((int) ($this->input['plugin_erm_actions_id'] ?? 0));
    }

    public function canUpdateItem(): bool
    {
        return self::canEditAction((int) ($this->fields['plugin_erm_actions_id'] ?? 0));
    }

    /** Unlinking also needs to see the work, unless it is in the trash or no longer exists. */
    public function canPurgeItem(): bool
    {
        if (!$this->canUpdateItem()) {
            return false;
        }
        $itemtype = (string) ($this->fields['itemtype'] ?? '');
        if (!in_array($itemtype, self::getLinkableItemtypes(), true)) {
            return false;
        }
        $work = new $itemtype();
        if (!$work->getFromDB((int) ($this->fields['items_id'] ?? 0)) || !empty($work->fields['is_deleted'])) {
            return true;
        }
        return $work->can((int) $work->getID(), READ);
    }

    public function canDeleteItem(): bool
    {
        return $this->canPurgeItem();
    }

    /** The checks above also guard direct calls of delete() (the legacy API runs can() first, code may not). */
    public function pre_deleteItem()
    {
        if (!$this->canPurgeItem()) {
            Issues::error('not_allowed', null, self::notAllowedText());
            return false;
        }
        return true;
    }

    private static function notAllowedText(): string
    {
        return __('You are not allowed to change the work associated to this action.', 'erm');
    }

    /**
     * Fields that the legacy REST API (and anything else built on getItems/getItem) must not return: the type, id and
     * comment of work the viewer cannot see. The expansion of dropdowns turns them into the title of the work, so
     * they are removed here, before that happens.
     *
     * @param array<string,mixed> $fields
     */
    public static function unsetUndisclosedFields(&$fields)
    {
        parent::unsetUndisclosedFields($fields);
        if (!is_array($fields) || (!array_key_exists('itemtype', $fields) && !array_key_exists('items_id', $fields) && !array_key_exists('comment', $fields))) {
            return;
        }
        // Visibility is decided from the stored row only: what the caller supplies (the legacy API also passes its
        // searchText through here) never proves anything. Anything that is not a stored row fails closed.
        $visible = false;
        $id = $fields['id'] ?? null;
        if (isset($fields['plugin_erm_actions_id']) && (is_int($id) || (is_string($id) && ctype_digit($id)))) {
            $stored = new self();
            if ($stored->getFromDB((int) $id)) {
                $itemtype = (string) $stored->fields['itemtype'];
                $itemsId = (int) $stored->fields['items_id'];
                $same = (!array_key_exists('itemtype', $fields) || (string) $fields['itemtype'] === $itemtype)
                    && (!array_key_exists('items_id', $fields) || (string) $fields['items_id'] === (string) $itemsId);
                $visible = $same && in_array($itemtype, self::getLinkableItemtypes(), true)
                    && (new $itemtype())->can($itemsId, READ);
            }
        }
        if (!$visible) {
            unset($fields['itemtype'], $fields['items_id'], $fields['comment']);
            if (isset($fields['_keys_names']) && is_array($fields['_keys_names'])) {
                unset($fields['_keys_names']['items_id'], $fields['_keys_names']['itemtype']);
            }
        }
    }

    /** Only the comment of a link can change, and only by who may update the action. */
    public function prepareInputForUpdate($input)
    {
        if (!$this->canUpdateItem()) {
            Issues::error('not_allowed', null, self::notAllowedText());
            return false;
        }
        $input = array_intersect_key($input, array_flip(['id', 'comment']));
        if (isset($input['comment'])) {
            $input['comment'] = mb_substr(trim((string) $input['comment']), 0, 255);
        }
        return $input;
    }

    public function prepareInputForAdd($input)
    {
        $actionId = (int) ($input['plugin_erm_actions_id'] ?? 0);
        if (!self::canEditAction($actionId)) {
            Issues::error('not_allowed', null, self::notAllowedText());
            return false;
        }
        $itemtype = (string) ($input['itemtype'] ?? '');
        if (!in_array($itemtype, self::getLinkableItemtypes(), true)) {
            Issues::error('invalid_itemtype', 'itemtype', __('Select an item to link.', 'erm'));
            return false;
        }
        $rawId = $input['items_id'] ?? '';
        $itemsId = (is_int($rawId) || (is_string($rawId) && ctype_digit($rawId))) ? (int) $rawId : 0;
        // The three reasons (missing, not visible, template) share one answer so that existence is not revealed
        if (!$this->targetAllowed($itemtype, $itemsId)) {
            Issues::error('invalid_target', 'items_id', __('The item does not exist or you are not allowed to see it.', 'erm'));
            return false;
        }
        if (countElementsInTable(self::getTable(), ['plugin_erm_actions_id' => $actionId, 'itemtype' => $itemtype, 'items_id' => $itemsId]) > 0) {
            Issues::error('already_linked', 'items_id', __('The item is already linked.', 'erm'));
            return false;
        }
        $clean = ['plugin_erm_actions_id' => $actionId, 'itemtype' => $itemtype, 'items_id' => $itemsId,
            'comment' => mb_substr(trim((string) ($input['comment'] ?? '')), 0, 255),
            'users_id' => (int) Session::getLoginUserID(),
            'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')];
        if (self::$creatingFromAction) {
            $clean['_created_from_action'] = 1;
        }
        return $clean;
    }

    private function targetAllowed(string $itemtype, int $itemsId): bool
    {
        if ($itemsId <= 0) {
            return false;
        }
        $work = new $itemtype();
        if (self::$creatingFromAction && $itemtype === \Ticket::class && $itemsId === self::$createdTicketId) {
            return $work->getFromDB($itemsId);
        }
        return $work->can($itemsId, READ) && empty($work->fields['is_template']);
    }

    public function post_addItem()
    {
        $format = empty($this->input['_created_from_action'])
            ? __('Associated work: %s linked', 'erm')
            : __('Associated work: %s created from the action', 'erm');
        $label = self::label((string) $this->fields['itemtype'], (int) $this->fields['items_id']);
        self::logOnAction((int) $this->fields['plugin_erm_actions_id'], $format, $label);
    }

    public function post_purgeItem()
    {
        $label = self::label((string) $this->fields['itemtype'], (int) $this->fields['items_id']);
        self::logOnAction((int) $this->fields['plugin_erm_actions_id'], __('Associated work: %s unlinked', 'erm'), $label);
    }

    // ---- Display ----

    /**
     * Links of an action as the current user may see them: type, title, state and due date only for work the user can
     * see (or that no longer exists, and has no title to hide); the rest is only counted.
     *
     * @param list<array<string,mixed>>|null $loaded result of ActionExecution::loadLinks() for this action, when the
     *                                              caller already has it (so that the work is loaded once)
     * @return array{items: list<array{id:int, itemtype:string, items_id:int, typeName:string, name:?string, url:?string,
     *     state:string, dueDate:?string, closedOn:?string, comment:string, linkedBy:string, date_creation:?string}>, hiddenCount:int}
     */
    public static function linksForDisplay(int $actionId, ?array $loaded = null): array
    {
        $items = [];
        $hidden = 0;
        foreach ($loaded ?? ActionExecution::loadLinks([$actionId], ActionExecution::now())[$actionId] ?? [] as $l) {
            $itemtype = $l['itemtype'];
            $name = null;
            $url = null;
            if ($l['state'] !== 'missing') {
                $work = in_array($itemtype, self::getLinkableItemtypes(), true) ? new $itemtype() : null;
                if ($work === null || !$work->can($l['items_id'], READ)) {
                    $hidden++;
                    continue;
                }
                $name = (string) ($work->fields['name'] ?? '');
                $url = $work->getLinkURL();
            }
            $items[] = [
                'id'            => $l['id'],
                'itemtype'      => $itemtype,
                'items_id'      => $l['items_id'],
                'typeName'      => in_array($itemtype, self::getLinkableItemtypes(), true) ? $itemtype::getTypeName(1) : $itemtype,
                'name'          => $name,
                'url'           => $url,
                'state'         => $l['state'],
                'dueDate'       => $l['due'],
                'closedOn'      => $l['closedOn'],
                'comment'       => $l['comment'],
                'linkedBy'      => $l['users_id'] > 0 ? getUserName($l['users_id']) : '',
                'date_creation' => $l['date_creation'],
            ];
        }
        return ['items' => $items, 'hiddenCount' => $hidden];
    }

    /** @return array<string,string> */
    public static function stateLabels(): array
    {
        return [
            'missing'     => __('Deleted from GLPI', 'erm'),
            'removed'     => __('In the trash', 'erm'),
            'closed'      => __('Closed', 'erm'),
            'started'     => __('In progress', 'erm'),
            'not_started' => __('Not started', 'erm'),
        ];
    }

    /**
     * Actions that carry out a ticket or a project task, limited to those of the risks the user can see.
     *
     * @return list<Action>
     */
    private static function visibleActionsOf(CommonDBTM $item): array
    {
        global $DB;
        $out = [];
        $ids = $DB->request(['SELECT' => 'plugin_erm_actions_id', 'FROM' => self::getTable(),
            'WHERE' => ['itemtype' => $item::class, 'items_id' => $item->getID()], 'ORDER' => 'plugin_erm_actions_id']);
        foreach ($ids as $row) {
            $action = new Action();
            if ($action->getFromDB((int) $row['plugin_erm_actions_id']) && $action->canViewItem()) {
                $out[] = $action;
            }
        }
        return $out;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || $item->isNewItem() || !Risk::canView()) {
            return '';
        }
        if ($item instanceof Action) {
            $n = countElementsInTable(self::getTable(), ['plugin_erm_actions_id' => $item->getID()]);
            return self::createTabEntry(self::getTypeName(), $n, null, 'ti ti-link');
        }
        if (in_array($item::class, self::getLinkableItemtypes(), true)) {
            // Only what the user can see is counted, and nothing is shown when there is nothing to show, so that
            // the tab does not reveal whether there are actions the user cannot see
            $n = count(self::visibleActionsOf($item));
            return $n > 0 ? self::createTabEntry(__('ERM actions', 'erm'), $n, null, Action::getIcon()) : '';
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || $item->isNewItem() || !Risk::canView()) {
            return false;
        }
        if ($item instanceof Action) {
            if (!$item->canViewItem()) {
                return false;
            }
            self::showForAction($item);
            return true;
        }
        if (in_array($item::class, self::getLinkableItemtypes(), true)) {
            $actions = self::visibleActionsOf($item);
            if ($actions === []) {
                return false;
            }
            self::showForWork($actions, $item instanceof \ProjectTask);
            return true;
        }
        return false;
    }

    /**
     * SQL condition on the links table: only links to work the current user can read. It mirrors Ticket::canViewItem
     * and ProjectTask::canViewItem as subqueries (no per-row work), and leaves out templates and work that no longer
     * exists. Used by the default WHERE of the legacy API and of GLPI's search, so what a caller filters or sorts on
     * can only be the columns of links to visible work.
     *
     * @return array<string,mixed>
     */
    public static function visibleWorkCriteria(): array
    {
        $table = self::getTable();
        return ['OR' => [
            ["$table.itemtype" => \Ticket::class, "$table.items_id" => new QuerySubQuery([
                'SELECT' => 'glpi_tickets.id', 'FROM' => 'glpi_tickets', 'WHERE' => self::visibleTicketsCriteria(),
            ])],
            ["$table.itemtype" => \ProjectTask::class, "$table.items_id" => new QuerySubQuery([
                'SELECT' => 'glpi_projecttasks.id', 'FROM' => 'glpi_projecttasks', 'WHERE' => self::visibleTasksCriteria(),
            ])],
        ]];
    }

    /** @return array<array-key,mixed> */
    private static function visibleTicketsCriteria(): array
    {
        $where = [getEntitiesRestrictCriteria('glpi_tickets', '', '', false)];
        if (Session::haveRight(\Ticket::$rightname, \Ticket::READALL)) {
            return $where;
        }
        $uid = (int) Session::getLoginUserID();
        $groups = array_map('intval', $_SESSION['glpigroups'] ?? []);
        $users = static fn(array $types): QuerySubQuery => new QuerySubQuery([
            'SELECT' => 'tickets_id', 'FROM' => 'glpi_tickets_users', 'WHERE' => ['users_id' => $uid, 'type' => $types]]);
        $byGroups = static fn(array $types): QuerySubQuery => new QuerySubQuery([
            'SELECT' => 'tickets_id', 'FROM' => 'glpi_groups_tickets', 'WHERE' => ['groups_id' => $groups, 'type' => $types]]);
        $ors = [];
        if (Session::haveRight(\Ticket::$rightname, \Ticket::READMY)) {
            $ors[] = ['glpi_tickets.users_id_recipient' => $uid];
            $ors[] = ['glpi_tickets.id' => $users([\CommonITILActor::REQUESTER, \CommonITILActor::OBSERVER])];
        }
        if ($groups !== [] && Session::haveRight(\Ticket::$rightname, \Ticket::READGROUP)) {
            $ors[] = ['glpi_tickets.id' => $byGroups([\CommonITILActor::REQUESTER, \CommonITILActor::OBSERVER])];
        }
        if (Session::haveRight(\Ticket::$rightname, \Ticket::READNEWTICKET)) {
            $ors[] = ['glpi_tickets.status' => \Ticket::INCOMING];
        }
        if (Session::haveRight(\Ticket::$rightname, \Ticket::READASSIGN)) {
            $ors[] = ['glpi_tickets.id' => $users([\CommonITILActor::ASSIGN])];
            if ($groups !== []) {
                $ors[] = ['glpi_tickets.id' => $byGroups([\CommonITILActor::ASSIGN])];
            }
        }
        if (Session::haveRightsOr(\TicketValidation::$rightname, \TicketValidation::getValidateRights())) {
            $ors[] = ['glpi_tickets.id' => new QuerySubQuery([
                'SELECT' => 'tickets_id', 'FROM' => 'glpi_ticketvalidations',
                'WHERE' => [\TicketValidation::getTargetCriteriaForUser($uid)],
            ])];
        }
        $where[] = $ors === [] ? new QueryExpression('0 = 1') : ['OR' => $ors];
        return $where;
    }

    /** @return array<array-key,mixed> */
    private static function visibleTasksCriteria(): array
    {
        return [
            getEntitiesRestrictCriteria('glpi_projecttasks', '', '', true),
            ['glpi_projecttasks.projects_id' => new QuerySubQuery(['SELECT' => 'id', 'FROM' => 'glpi_projects'])],
            self::projectTaskCondition()['WHERE'],
        ];
    }

    /**
     * Condition for the project task dropdown: what ProjectTask::canViewItem() lets the user see, as SQL. The generic
     * dropdown only restricts by entity, so without this a user with "own tasks only" would get the title of any task.
     * Templates are never offered. Entity access is applied by the dropdown itself.
     *
     * @return array{WHERE: array<int|string, mixed>}
     */
    public static function projectTaskCondition(): array
    {
        $uid = (int) Session::getLoginUserID();
        $groups = array_map('intval', $_SESSION['glpigroups'] ?? []);
        $where = ['glpi_projecttasks.is_template' => 0];
        if (Session::haveRight(\Project::$rightname, \Project::READALL)) {
            return ['WHERE' => $where];
        }
        $ors = [];
        if (Session::haveRight(\Project::$rightname, \Project::READMY)) {
            $teamOr = [['itemtype' => 'User', 'items_id' => $uid]];
            $projectOr = ['users_id' => $uid];
            if ($groups !== []) {
                $teamOr[] = ['itemtype' => 'Group', 'items_id' => $groups];
                $projectOr = ['OR' => ['users_id' => $uid, 'groups_id' => $groups]];
            }
            $ors[] = ['glpi_projecttasks.projects_id' => new QuerySubQuery([
                'SELECT' => 'id',
                'FROM'   => 'glpi_projects',
                'WHERE'  => ['OR' => [
                    $projectOr,
                    ['id' => new QuerySubQuery(['SELECT' => 'projects_id', 'FROM' => 'glpi_projectteams', 'WHERE' => ['OR' => $teamOr]])],
                ]],
            ])];
        }
        if (Session::haveRight(\ProjectTask::$rightname, \ProjectTask::READMY)) {
            $teamOr = [['itemtype' => 'User', 'items_id' => $uid]];
            if ($groups !== []) {
                $teamOr[] = ['itemtype' => 'Group', 'items_id' => $groups];
            }
            $ors[] = ['glpi_projecttasks.users_id' => $uid];
            $ors[] = ['glpi_projecttasks.id' => new QuerySubQuery(['SELECT' => 'projecttasks_id', 'FROM' => 'glpi_projecttaskteams',
                'WHERE' => ['OR' => $teamOr]])];
        }
        $where[] = $ors === [] ? new QueryExpression('0 = 1') : ['OR' => $ors];
        return ['WHERE' => $where];
    }

    /**
     * Unique number for the ids of the pickers and their labels (HTML ids only, nothing security related): the
     * clock plus a counter, so two tabs loaded in the same page never share an id.
     */
    private static function uniqueRand(): int
    {
        static $counter = 0;
        $counter++;
        return ((int) (hrtime(true) / 1000) % 100000000) * 10 + ($counter % 10);
    }

    /**
     * Pickers of the work to link, only with what the user can see: tickets through the core dropdown (which applies
     * the visibility of tickets) and project tasks with projectTaskCondition().
     *
     * @return list<array{itemtype:string, label:string, html:string}>
     */
    public static function pickers(): array
    {
        // An explicit "rand" gives the picker a known id (dropdown_items_id<rand>) for the label that names it
        $ticketRand = self::uniqueRand();
        $taskRand = self::uniqueRand();
        return [
            ['itemtype' => \Ticket::class, 'label' => \Ticket::getTypeName(1), 'control' => 'dropdown_items_id' . $ticketRand,
                'html' => Dropdown::show(\Ticket::class, ['name' => 'items_id', 'rand' => $ticketRand, 'display' => false, 'width' => '100%', 'comments' => false])],
            ['itemtype' => \ProjectTask::class, 'label' => \ProjectTask::getTypeName(1), 'control' => 'dropdown_items_id' . $taskRand,
                'html' => Dropdown::show(\ProjectTask::class, ['name' => 'items_id', 'rand' => $taskRand, 'display' => false, 'width' => '100%',
                    'condition' => self::projectTaskCondition(),
                    // "comments" makes Dropdown::show() register a second IDOR token without the condition, which
                    // would list every task of the entity
                    'comments' => false])],
        ];
    }

    /** Tab on the action: the work that carries it out, the computed status and the forms to link or create work. */
    private static function showForAction(Action $action): void
    {
        $id = (int) $action->getID();
        // One load gives both the computed status and the list of links
        $now = ActionExecution::now();
        $loaded = ActionExecution::loadLinks([$id], $now)[$id] ?? [];
        $exec = ActionExecution::evaluate(['status' => (string) $action->fields['status'], 'due_date' => $action->fields['due_date']], $loaded, $now);
        $links = self::linksForDisplay($id, $loaded);
        $canEdit = self::canEditAction($id);
        $assignRand = self::uniqueRand();
        $pickers = [];
        $defaults = ['name' => '', 'content' => '', 'users_id_assign' => 0];
        if ($canEdit) {
            $pickers = self::pickers();
            $defaults = self::ticketDefaults($action);
        }
        TemplateRenderer::getInstance()->display('@erm/action_items_tab.html.twig', [
            'mode'         => 'action',
            'badge'        => ActionExecution::badge($exec),
            'items'        => $links['items'],
            'hidden_text'  => $links['hiddenCount'] > 0
                ? sprintf(_n('%d associated item you cannot see', '%d associated items you cannot see', $links['hiddenCount'], 'erm'), $links['hiddenCount'])
                : '',
            'states'       => self::stateLabels(),
            'can_edit'     => $canEdit,
            'can_create_ticket' => $canEdit && \Ticket::canCreate(),
            'pickers'      => $pickers,
            'defaults'     => $defaults,
            'action_id'    => $id,
            'assign_control' => 'dropdown_users_id_assign' . $assignRand,
            'assign_dropdown' => $canEdit && \Ticket::canCreate()
                ? \User::dropdown(['name' => 'users_id_assign', 'value' => $defaults['users_id_assign'], 'right' => 'all',
                    'entity' => (int) $action->fields['entities_id'], 'display' => false, 'rand' => $assignRand])
                : '',
            'form'         => plugin_erm_url('front/action_item.form.php'),
        ]);
    }

    /**
     * Tab on a ticket or project task: the actions of the risks the user can see that it carries out.
     *
     * @param list<Action> $actions
     */
    private static function showForWork(array $actions, bool $isTask = false): void
    {
        $exec = ActionExecution::forActions(array_map(fn(Action $a): int => (int) $a->getID(), $actions), ActionExecution::now());
        $statuses = Scale::actionStatuses();
        $rows = [];
        foreach ($actions as $a) {
            $risk = new Risk();
            $hasRisk = $risk->getFromDB((int) $a->fields['plugin_erm_risks_id']);
            $rows[] = [
                'link'      => $a->getLink(),
                'risk'      => $hasRisk ? $risk->getLink() : '',
                'owner'     => $a->fields['users_id'] ? getUserName((int) $a->fields['users_id']) : '',
                'due_date'  => $a->fields['due_date'],
                'declared'  => $statuses[$a->fields['status']] ?? $a->fields['status'],
                'execution' => ActionExecution::badge($exec[(int) $a->getID()] ?? []),
            ];
        }
        TemplateRenderer::getInstance()->display('@erm/action_items_tab.html.twig', ['mode' => 'work', 'rows' => $rows, 'is_task' => $isTask]);
    }

    // ---- Create a ticket from the action ----

    /** @return array{name:string, content:string, users_id_assign:int} */
    public static function ticketDefaults(Action $action): array
    {
        global $CFG_GLPI;
        $risk = new Risk();
        $lines = [trim((string) ($action->fields['comment'] ?? ''))];
        if ($risk->getFromDB((int) $action->fields['plugin_erm_risks_id'])) {
            $lines[] = sprintf('%s: %s - %s', __('Risk', 'erm'), $risk->fields['code'], $risk->fields['name']);
        }
        $url = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/') . Action::getFormURLWithID((int) $action->getID(), false);
        $lines[] = sprintf('%s: %s', __('Action', 'erm'), $url);
        return ['name' => (string) $action->fields['name'], 'content' => implode("\n\n", array_filter($lines, fn($l) => $l !== '')),
            'users_id_assign' => (int) ($action->fields['users_id'] ?? 0)];
    }

    /**
     * Creates a ticket for the action and links it, all or nothing.
     *
     * @param array<string,mixed> $fields name, content and users_id_assign
     * @return array{ok:bool, dryRun:bool, id:?int, errors:list<array{code:string, field:?string, message:string}>,
     *               warnings:list<array{code:string, field:?string, message:string}>}
     */
    public static function createTicket(int $actionId, array $fields): array
    {
        return ApiWriter::run(false, static function () use ($actionId, $fields): int|false {
            $action = new Action();
            if (!\Ticket::canCreate() || !self::canEditAction($actionId) || !$action->getFromDB($actionId)) {
                Issues::error('not_allowed', null, self::notAllowedText());
                return false;
            }
            $uid = (int) Session::getLoginUserID();
            $entity = (int) $action->fields['entities_id'];
            $ticket = new \Ticket();
            $text = trim((string) ($fields['content'] ?? ''));
            $input = [
                'name' => trim((string) ($fields['name'] ?? '')),
                'content' => $text === '' ? '' : '<p>' . str_replace("\n", '<br>', htmlescape($text)) . '</p>',
                'entities_id' => $entity,
                '_actors' => ['requester' => [['itemtype' => \User::class, 'items_id' => $uid]]],
            ];
            // GLPI's own rule for creating a ticket in that entity (direct access, not through a recursive action)
            if (!$ticket->can(-1, CREATE, $input)) {
                Issues::error('not_allowed', null, self::notAllowedText());
                return false;
            }
            $assign = (int) ($fields['users_id_assign'] ?? 0);
            if ($assign > 0) {
                if ($ticket->canAssign() && self::assignable($assign, $entity)) {
                    $input['_actors']['assign'] = [['itemtype' => \User::class, 'items_id' => $assign]];
                } else {
                    $assign = 0;
                    Issues::warning('assign_dropped', 'users_id_assign', self::assignDroppedText());
                }
            }
            $ticketId = $ticket->add($input);
            if (!$ticketId) {
                Issues::error('ticket_rejected', null, __('The ticket could not be created. Create it in GLPI and link it to the action afterwards.', 'erm'));
                return false;
            }
            self::$creatingFromAction = true;
            self::$createdTicketId = (int) $ticketId;
            try {
                $linkId = (new self())->add(['plugin_erm_actions_id' => $actionId, 'itemtype' => \Ticket::class, 'items_id' => (int) $ticketId]);
            } finally {
                self::$creatingFromAction = false;
                self::$createdTicketId = null;
            }
            $where = ['tickets_id' => (int) $ticketId, 'users_id' => $assign, 'type' => \CommonITILActor::ASSIGN];
            if ($linkId && $assign > 0 && countElementsInTable('glpi_tickets_users', $where) === 0) {
                Issues::warning('assign_dropped', 'users_id_assign', self::assignDroppedText());
            }
            return $linkId ? (int) $ticketId : false;
        });
    }

    private static function assignDroppedText(): string
    {
        return __('The ticket was created without an assignee because it could not be assigned to that user.', 'erm');
    }

    /** An active user with access to the entity of the ticket. */
    private static function assignable(int $usersId, int $entity): bool
    {
        $user = new \User();
        return $user->getFromDB($usersId) && (int) $user->fields['is_active'] === 1 && empty($user->fields['is_deleted'])
            && in_array($entity, array_map('intval', \Profile_User::getUserEntities($usersId, true)), true);
    }
}
