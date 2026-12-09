import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import type Mithril from 'mithril';
import Allowances from './Allowances';
import PacerNotice from './components/PacerNotice';

export { default as extend } from './extend';

/** The vnode with this class somewhere under `node`, before Mithril normalises the tree. */
function findByClass(node: any, className: string): any {
  if (!node || typeof node !== 'object') return null;
  if (Array.isArray(node)) {
    for (const child of node) {
      const found = findByClass(child, className);
      if (found) return found;
    }
    return null;
  }
  if (typeof node.attrs?.className === 'string' && node.attrs.className.split(' ').includes(className)) return node;

  return findByClass(node.children, className);
}

app.initializers.add('ernestdefoe-pacer', () => {
  const allowances = new Allowances();

  // Ask where the member stands each time a new discussion is being written: no page load pays for it.
  extend('flarum/forum/components/DiscussionComposer', 'oninit', function () {
    if (app.session.user) allowances.load();
  });

  // The notice, between the title/tags row and the editor.
  extend('flarum/forum/components/DiscussionComposer', 'view', function (this: any, vdom: Mithril.Vnode) {
    const tags: any[] = this.composer.fields?.tags || [];
    const limits = allowances.for(tags.map((tag) => Number(tag.id())));
    if (!limits.length) return;

    const content = findByClass(vdom, 'ComposerBody-content');
    if (Array.isArray(content?.children)) {
      content.children.splice(1, 0, <PacerNotice limits={limits} storeUrl={allowances.storeUrl} composer={this.composer} />);
    }
  });

  // Only sent when the member chose to spend a credit for a tag that needs one.
  extend('flarum/forum/components/DiscussionComposer', 'data', function (this: any, data: Record<string, unknown>) {
    const tags: any[] = this.composer.fields?.tags || [];
    const needs = allowances.for(tags.map((tag) => Number(tag.id()))).some((limit) => limit.used >= limit.max && !limit.pass && limit.credits > 0);
    if (needs && this.composer.fields.pacerUseCredit) data.pacerUseCredit = true;
  });
});
