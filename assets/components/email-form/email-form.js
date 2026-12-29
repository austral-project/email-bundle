/*
 * This file is part of the Austral Email Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { DomEventManager } from "@austral/design";
import abstractComponent from "@austral/design/core/abstract/abstractComponent";

/**
 * Form of a template of email: [data-email-form] is the block of the preview, its JSON {url, token, keyname, system,
 * language}.
 *
 * - The tiles of the layouts ([data-email-layout] in [data-email-layouts]) write the name of the layout in the hidden field
 *   of the form (data-email-source="layout"), the chosen one has aria-pressed="true".
 * - The texts being written (data-email-source="subject", "content" and "layout") are posted to "url" in the iframe of the
 *   block: the server renders them, nothing is saved.
 */
export default class EmailForm extends abstractComponent {

  // Time without typing before the preview is asked again (ms).
  static DELAY = 500;

  static initComponent() {
    super.initComponent("email-form");
  }

  create(element) {
    super.create(element);
    this.form = element.closest("form");
    this.options = JSON.parse(element.dataset.emailForm);
    this.iframe = element.querySelector("iframe");
    this.refresh();
  }

  addEventListener() {
    super.addEventListener();
    if(!this.form) {
      return;
    }
    DomEventManager.addListener("input", (event) => this.onChange(event), this.form);
    // The editor of the content and the selects dispatch their own event
    DomEventManager.addListener("component::form.change", () => this.refreshLater(), this.form);
    DomEventManager.addListener("click", (event) => {
      const tile = event.target.closest?.("[data-email-layout]");
      if(tile) {
        this.chooseLayout(tile);
      }
    }, this.form);
  }

  /**
   * @param {InputEvent} event
   * @return {void}
   */
  onChange(event) {
    if(event.target.matches?.("[data-email-source]")) {
      this.refreshLater();
    }
  }

  /**
   * @param {HTMLButtonElement} tile
   * @return {void}
   */
  chooseLayout(tile) {
    tile.closest("[data-email-layouts]").querySelectorAll("[data-email-layout]").forEach((other) => {
      other.setAttribute("aria-pressed", other === tile ? "true" : "false");
    });
    const field = this.source("layout");
    if(field) {
      field.value = tile.dataset.emailLayout;
      DomEventManager.dispatch("component::form.change", { key: field.id, change: true }, this.form);
    }
    this.refresh();
  }

  /**
   * @param {string} name
   * @return {HTMLInputElement|HTMLTextAreaElement|null}
   */
  source(name) {
    return this.form?.querySelector("[data-email-source=\"" + name + "\"]") ?? null;
  }

  /**
   * @return {void}
   */
  refreshLater() {
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.refresh(), EmailForm.DELAY);
  }

  /**
   * Posts the texts in the iframe, with a form of its own: a form cannot be in the one of the template.
   *
   * @return {void}
   */
  refresh() {
    clearTimeout(this.timer);
    if(!this.form || !this.iframe || !this.element.isConnected) {
      return;
    }
    const draft = document.createElement("form");
    draft.method = "post";
    draft.action = this.options.url;
    draft.target = this.iframe.name;
    draft.hidden = true;
    const values = {
      _token: this.options.token,
      keyname: this.options.keyname,
      system: this.options.system,
      language: this.options.language,
      subject: this.source("subject")?.value ?? "",
      content: this.source("content")?.value ?? "",
      layout: this.source("layout")?.value ?? ""
    };
    Object.entries(values).forEach(([name, value]) => {
      const field = document.createElement("textarea");
      field.name = name;
      field.value = value;
      draft.appendChild(field);
    });
    document.body.appendChild(draft);
    HTMLFormElement.prototype.submit.call(draft);
    draft.remove();
  }

}
DomEventManager.addListener("component::initialize", () => {
  EmailForm.initComponent();
});
