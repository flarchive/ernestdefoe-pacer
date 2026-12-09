import app from 'flarum/admin/app';
import type Mithril from 'mithril';
import ExtensionPage, { type ExtensionPageAttrs } from 'flarum/admin/components/ExtensionPage';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Select from 'flarum/common/components/Select';
import Switch from 'flarum/common/components/Switch';
import extractText from 'flarum/common/utils/extractText';
import type Group from 'flarum/common/models/Group';
import type Tag from 'ext:flarum/tags/common/models/Tag';
import type Rule from '../../common/models/Rule';
import type { GroupLimit } from '../../common/models/Rule';

type Unit = 'hours' | 'days';
type Period = { amount: string; unit: Unit };
type GroupDraft = { groupId: string; noLimit: boolean; max: string } & Period;
type Draft = { rule: Rule | null; tagId: string; includeChildren: boolean; max: string; groups: GroupDraft[]; busy: boolean } & Period;

const toPeriod = (hours: number): Period =>
  hours % 24 === 0 ? { amount: String(hours / 24), unit: 'days' } : { amount: String(hours), unit: 'hours' };
const toHours = (p: Period) => Math.max(1, Math.round(Number(p.amount) || 0)) * (p.unit === 'days' ? 24 : 1);

/**
 * Administration → Pacer: one card per limited tag. A card is edited in place and saved on its
 * own; a new one starts with no tag until one is chosen.
 */
export default class RulesPage extends ExtensionPage {
  private drafts: Draft[] | null = null;

  oninit(vnode: Mithril.Vnode<ExtensionPageAttrs, this>) {
    super.oninit(vnode);

    Promise.all([app.store.find<Rule[]>('pacer-rules'), app.tagList.load(['parent'])])
      .then(([rules]) => {
        this.drafts = rules.map((rule) => this.draftFrom(rule));
      })
      .catch(() => {
        // The request already showed its error; show the empty list rather than a spinner forever.
        this.drafts = [];
      })
      .finally(() => m.redraw());
  }

  content() {
    return (
      <div className="ExtensionPage-settings PacerRules">
        <div className="container">
          <h3>{app.translator.trans('ernestdefoe-pacer.admin.rules.heading')}</h3>
          <p className="helpText">{app.translator.trans('ernestdefoe-pacer.admin.rules.intro')}</p>
          {'ernestdefoe-kiosk' in app.data.extensions && (
            <p className="helpText PacerRules-kiosk">{app.translator.trans('ernestdefoe-pacer.admin.rules.kiosk_note')}</p>
          )}

          {this.drafts === null ? <LoadingIndicator /> : this.list(this.drafts)}
        </div>
      </div>
    );
  }

  private list(drafts: Draft[]) {
    return (
      <div className="PacerRules-list">
        {drafts.length === 0 && <p className="PacerRules-empty">{app.translator.trans('ernestdefoe-pacer.admin.rules.empty')}</p>}
        {drafts.map((draft) => this.card(draft))}
        <Button className="Button" icon="fas fa-plus" onclick={() => drafts.push(this.blank())}>
          {app.translator.trans('ernestdefoe-pacer.admin.rules.add_button')}
        </Button>
      </div>
    );
  }

  private card(draft: Draft) {
    return (
      <div className="PacerRules-card" key={draft.rule?.id() ?? 'new'}>
        {this.limitRow(draft)}
        <Switch state={draft.includeChildren} onchange={(value: boolean) => (draft.includeChildren = value)}>
          {app.translator.trans('ernestdefoe-pacer.admin.rules.include_children')}
        </Switch>
        {this.groupsSection(draft)}
        {this.actions(draft)}
      </div>
    );
  }

  /** The tag (fixed once saved), how many, and every how long. */
  private limitRow(draft: Draft) {
    const taken = new Set((this.drafts ?? []).filter((d) => d !== draft && d.rule).map((d) => d.tagId));

    return (
      <div className="PacerRules-row">
        <label className="PacerRules-field PacerRules-field--tag">
          <span>{app.translator.trans('ernestdefoe-pacer.admin.rules.tag_label')}</span>
          <Select
            value={'t' + draft.tagId}
            disabled={!!draft.rule}
            options={this.tagOptions(taken)}
            onchange={(value: string) => (draft.tagId = value.slice(1))}
          />
        </label>
        <label className="PacerRules-field PacerRules-field--max">
          <span>{app.translator.trans('ernestdefoe-pacer.admin.rules.max_label')}</span>
          <input
            className="FormControl"
            type="number"
            min="0"
            max="1000"
            value={draft.max}
            oninput={(e: Event) => (draft.max = (e.target as HTMLInputElement).value)}
          />
        </label>
        {this.periodFields(draft)}
      </div>
    );
  }

  private groupsSection(draft: Draft) {
    return (
      <div className="PacerRules-groups">
        <h4>{app.translator.trans('ernestdefoe-pacer.admin.rules.groups_heading')}</h4>
        <p className="helpText">{app.translator.trans('ernestdefoe-pacer.admin.rules.groups_help')}</p>
        {draft.groups.map((group) => this.groupRow(draft, group))}
        <Button
          className="Button Button--link"
          icon="fas fa-plus"
          onclick={() => draft.groups.push({ groupId: '', noLimit: false, max: draft.max, amount: draft.amount, unit: draft.unit })}
        >
          {app.translator.trans('ernestdefoe-pacer.admin.rules.add_group_button')}
        </Button>
      </div>
    );
  }

  private actions(draft: Draft) {
    return (
      <div className="PacerRules-actions">
        <Button className="Button Button--primary" loading={draft.busy} disabled={!draft.tagId} onclick={() => this.save(draft)}>
          {app.translator.trans('ernestdefoe-pacer.admin.rules.save_button')}
        </Button>
        <Button className="Button Button--danger" disabled={draft.busy} onclick={() => this.remove(draft)}>
          {app.translator.trans('ernestdefoe-pacer.admin.rules.delete_button')}
        </Button>
      </div>
    );
  }

  private periodFields(target: Period) {
    return (
      <label className="PacerRules-field PacerRules-field--period">
        <span>{app.translator.trans('ernestdefoe-pacer.admin.rules.period_label')}</span>
        <span className="PacerRules-period">
          <input
            className="FormControl"
            type="number"
            min="1"
            value={target.amount}
            oninput={(e: Event) => (target.amount = (e.target as HTMLInputElement).value)}
          />
          <Select
            value={target.unit}
            options={{
              hours: extractText(app.translator.trans('ernestdefoe-pacer.admin.rules.unit_hours')),
              days: extractText(app.translator.trans('ernestdefoe-pacer.admin.rules.unit_days')),
            }}
            onchange={(value: Unit) => (target.unit = value)}
          />
        </span>
      </label>
    );
  }

  private groupRow(draft: Draft, group: GroupDraft) {
    return (
      <div className="PacerRules-row PacerRules-groupRow">
        <label className="PacerRules-field PacerRules-field--tag">
          <Select value={'g' + group.groupId} options={this.groupOptions()} onchange={(value: string) => (group.groupId = value.slice(1))} />
        </label>
        <Switch state={group.noLimit} onchange={(value: boolean) => (group.noLimit = value)}>
          {app.translator.trans('ernestdefoe-pacer.admin.rules.no_limit')}
        </Switch>
        {!group.noLimit && [
          <label className="PacerRules-field PacerRules-field--max">
            <span>{app.translator.trans('ernestdefoe-pacer.admin.rules.max_label')}</span>
            <input
              className="FormControl"
              type="number"
              min="0"
              max="1000"
              value={group.max}
              oninput={(e: Event) => (group.max = (e.target as HTMLInputElement).value)}
            />
          </label>,
          this.periodFields(group),
        ]}
        <Button
          className="Button Button--icon Button--link"
          icon="fas fa-times"
          aria-label={app.translator.trans('ernestdefoe-pacer.admin.rules.remove_button')}
          onclick={() => draft.groups.splice(draft.groups.indexOf(group), 1)}
        />
      </div>
    );
  }

  private save(draft: Draft) {
    const groupLimits: GroupLimit[] = draft.groups
      .filter((g) => g.groupId)
      .map((g) => ({ groupId: Number(g.groupId), max: g.noLimit ? null : Math.max(0, Math.round(Number(g.max) || 0)), periodHours: toHours(g) }));

    const attributes: Record<string, unknown> = {
      includeChildren: draft.includeChildren,
      max: Math.max(0, Math.round(Number(draft.max) || 0)),
      periodHours: toHours(draft),
      groupLimits,
    };
    if (!draft.rule) attributes.tagId = Number(draft.tagId);

    draft.busy = true;
    (draft.rule ?? app.store.createRecord<Rule>('pacer-rules'))
      .save(attributes)
      .then((rule) => {
        Object.assign(draft, this.draftFrom(rule));
        app.alerts.show({ type: 'success' }, app.translator.trans('ernestdefoe-pacer.admin.rules.saved'));
      })
      .catch(() => {
        /* the request already showed its error */
      })
      .finally(() => {
        draft.busy = false;
        m.redraw();
      });
  }

  private remove(draft: Draft) {
    const drop = () => this.drafts?.splice(this.drafts.indexOf(draft), 1);
    if (!draft.rule) {
      drop();
      return;
    }

    if (
      !confirm(
        extractText(app.translator.trans('ernestdefoe-pacer.admin.rules.delete_confirmation', { tag: (draft.rule.tag() || null)?.name() ?? '' }))
      )
    )
      return;

    draft.busy = true;
    draft.rule
      .delete()
      .then(drop)
      .catch(() => {
        /* the request already showed its error */
        draft.busy = false;
      })
      .finally(() => m.redraw());
  }

  /**
   * Option keys carry a letter: number-like keys would be put first and sorted by the browser's
   * object order, moving the placeholder to the end.
   */
  private tagOptions(taken: Set<string>) {
    const options: Record<string, string | { label: string; disabled?: boolean }> = {
      t: extractText(app.translator.trans('ernestdefoe-pacer.admin.rules.tag_placeholder')),
    };
    for (const tag of this.tags()) {
      options['t' + tag.id()] = { label: (tag.parent() ? '— ' : '') + tag.name(), disabled: taken.has(tag.id()!) };
    }

    return options;
  }

  private groupOptions() {
    const options: Record<string, string> = { g: extractText(app.translator.trans('ernestdefoe-pacer.admin.rules.group_placeholder')) };
    for (const group of app.store.all<Group>('groups')) {
      if (!['1', '2'].includes(group.id()!)) options['g' + group.id()] = group.namePlural();
    }

    return options;
  }

  /** Every tag, children straight after their parent. */
  private tags(): Tag[] {
    const all = app.store.all<Tag>('tags');
    const top = all.filter((tag) => !tag.parent()).sort((a, b) => (a.position() ?? 999) - (b.position() ?? 999) || a.name().localeCompare(b.name()));

    return top.flatMap((parent) => [
      parent,
      ...all.filter((tag) => tag.parent() === parent).sort((a, b) => (a.position() ?? 999) - (b.position() ?? 999)),
    ]);
  }

  private blank(): Draft {
    return { rule: null, tagId: '', includeChildren: true, max: '1', amount: '3', unit: 'days', groups: [], busy: false };
  }

  private draftFrom(rule: Rule): Draft {
    return {
      rule,
      tagId: String(rule.tagId()),
      includeChildren: rule.includeChildren(),
      max: String(rule.max()),
      ...toPeriod(rule.periodHours()),
      groups: (rule.groupLimits() ?? []).map((g) => ({
        groupId: String(g.groupId),
        noLimit: g.max === null,
        max: String(g.max ?? 1),
        ...toPeriod(g.periodHours),
      })),
      busy: false,
    };
  }
}
