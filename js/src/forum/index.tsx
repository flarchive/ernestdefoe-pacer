import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import type Mithril from 'mithril';
import type ItemList from 'flarum/common/utils/ItemList';
import Allowances from './Allowances';
import PacerNotice from './components/PacerNotice';

export { default as extend } from './extend';

app.initializers.add('ernestdefoe-pacer', () => {
  const allowances = new Allowances();

  // Ask where the member stands each time a new discussion is being written: no page load pays for it.
  extend('flarum/forum/components/DiscussionComposer', 'oninit', function () {
    if (app.session.user) allowances.load();
  });

  // The notice, last in the composer's header (under the title and tags), through core's item list.
  extend('flarum/forum/components/DiscussionComposer', 'headerItems', function (this: any, items: ItemList<Mithril.Children>) {
    const tags: any[] = this.composer.fields?.tags || [];
    const limits = allowances.for(tags.map((tag) => Number(tag.id())));
    if (!limits.length) return;

    items.add('pacerNotice', <PacerNotice limits={limits} storeUrl={allowances.storeUrl} composer={this.composer} />, -100);
  });

  // Only sent when the member chose to spend a credit for a tag that needs one.
  extend('flarum/forum/components/DiscussionComposer', 'data', function (this: any, data: Record<string, unknown>) {
    const tags: any[] = this.composer.fields?.tags || [];
    const needs = allowances.for(tags.map((tag) => Number(tag.id()))).some((limit) => limit.used >= limit.max && !limit.pass && limit.credits > 0);
    if (needs && this.composer.fields.pacerUseCredit) data.pacerUseCredit = true;
  });
});
