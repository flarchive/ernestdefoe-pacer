import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import type { Limit } from '../Allowances';

interface Attrs extends ComponentAttrs {
  limits: Limit[];
  storeUrl: string | null;
  composer: any;
}

/**
 * Above the editor, for each limited tag the discussion is going into: how many are left, or
 * when the next one can start (relative, with the exact time), and, when the member holds
 * listing credits, the choice to spend one.
 */
export default class PacerNotice extends Component<Attrs> {
  view() {
    const blocked = this.attrs.limits.some(
      (limit) => limit.used >= limit.max && !limit.pass && !(limit.credits > 0 && this.attrs.composer.fields.pacerUseCredit)
    );

    return (
      <div className={classList('PacerNotice', blocked && 'PacerNotice--blocked')} role="status">
        <Icon name={blocked ? 'fas fa-hourglass-half' : 'fas fa-circle-info'} className="PacerNotice-icon" />
        <div className="PacerNotice-body">{this.attrs.limits.map((limit) => this.line(limit))}</div>
      </div>
    );
  }

  private line(limit: Limit) {
    const tag = limit.tagName;

    if (limit.used < limit.max) {
      return <p>{app.translator.trans('ernestdefoe-pacer.forum.composer.remaining', { count: limit.max - limit.used, tag })}</p>;
    }
    if (limit.pass) {
      return <p>{app.translator.trans('ernestdefoe-pacer.forum.composer.pass', { tag })}</p>;
    }

    const when = limit.nextAt ? dayjs(limit.nextAt) : null;
    const composer = this.attrs.composer;

    return (
      <div className="PacerNotice-limit">
        <p>
          {when
            ? app.translator.trans('ernestdefoe-pacer.forum.composer.wait', { tag, time: when.fromNow(), date: when.format('llll') })
            : app.translator.trans('ernestdefoe-pacer.forum.composer.not_allowed', { tag })}
        </p>
        {limit.credits > 0 && (
          <label className="PacerNotice-credit">
            <input
              type="checkbox"
              checked={!!composer.fields.pacerUseCredit}
              onchange={(e: Event) => {
                composer.fields.pacerUseCredit = (e.target as HTMLInputElement).checked;
              }}
            />
            <span>{app.translator.trans('ernestdefoe-pacer.forum.composer.use_credit', { count: limit.credits })}</span>
          </label>
        )}
        {this.attrs.storeUrl && (
          <a className="PacerNotice-buy" href={this.attrs.storeUrl}>
            <Icon name="fas fa-cart-shopping" />
            {app.translator.trans('ernestdefoe-pacer.forum.composer.buy')}
          </a>
        )}
      </div>
    );
  }
}
