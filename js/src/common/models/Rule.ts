import Model from 'flarum/common/Model';
import type Tag from 'ext:flarum/tags/common/models/Tag';

export type GroupLimit = { groupId: number; max: number | null; periodHours: number };

/** A posting limit for a tag, as Api\RuleResource serializes it. */
export default class Rule extends Model {
  tagId = Model.attribute<number>('tagId');
  includeChildren = Model.attribute<boolean>('includeChildren');
  max = Model.attribute<number>('max');
  periodHours = Model.attribute<number>('periodHours');
  groupLimits = Model.attribute<GroupLimit[]>('groupLimits');
  tag = Model.hasOne<Tag | null>('tag');
}
