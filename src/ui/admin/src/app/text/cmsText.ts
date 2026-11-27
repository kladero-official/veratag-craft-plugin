export type CmsUiText = Readonly<{
  htmlDocumentTitle: string;
  contentOverviewIntro: string;
  contentOverviewStoredCount: string;
  renderScriptExplanation: string;
  renderScriptStatusCaption: string;
  overviewChannelIntro: string;
  setupRequiredIntro: string;
  setupRequiredInstructions: string;
  welcomeIntro: string;
  welcomeHowItWorksHeading: string;
  welcomeConnectionDescription: string;
  welcomePullPushDescription: string;
  welcomePageDeliveryDescription: string;
  pullKeyIntro: string;
  pullKeyUsage: string;
  pullFrequency: string;
  pushKeyIntro: string;
  pushEndpointIntro: string;
  removeSuccess: string;
  removePartialSuccess: string;
  removeFailure: string;
  removeDescription: string;
  removeLocalDataWarning: string;
  removeResetWarning: string;
  removeBackendScopeWarning: string;
  removeReconnectHint: string;
  verificationAdminAccess: string;
  verificationConnectionIntro: string;
  verificationFileCreation: string;
  verificationAdminAccessReminder: string;
  languageSitePreferred: string;
  languageFallback: string;
  latestPullIntro: string;
  latestPullConfigureKey: string;
  latestPullNextRun: string;
  latestPushIntro: string;
  hostCurrentTimeLabel: string;
  hostRunnerDisabledLabel: string;
}>;

export const cmsText: CmsUiText = {
  htmlDocumentTitle: "vera[tag] — Craft CMS | Kladero",
  contentOverviewIntro:
    "Content registered in the local vera[tag] Craft CMS plugin database is listed below.",
  contentOverviewStoredCount:
    "The vera[tag] Craft CMS plugin stores the following content items.",
  renderScriptExplanation:
    "The vera[tag] Craft CMS plugin also stores the disclosure renderer locally.",
  renderScriptStatusCaption:
    "Renderer files kept by the vera[tag] Craft CMS plugin.",
  overviewChannelIntro:
    "These are the channel details registered for this Craft CMS site.",
  setupRequiredIntro:
    "The vera[tag] Craft CMS plugin needs a pull API key to finish setup.",
  setupRequiredInstructions:
    "Connect your Craft CMS site using the channel instructions in vera[tag].",
  welcomeIntro:
    "Welcome! The vera[tag] Craft CMS plugin connects this site to the vera[tag] platform.",
  welcomeHowItWorksHeading: "How the vera[tag] Craft CMS Plugin Works",
  welcomeConnectionDescription:
    "Link this Craft CMS plugin to the corresponding vera[tag] channel.",
  welcomePullPushDescription:
    "The Craft CMS plugin retrieves disclosure updates regularly or receives signed updates.",
  welcomePageDeliveryDescription:
    "On an eligible Craft CMS page, the plugin delivers the disclosure data and renderer.",
  pullKeyIntro:
    "The pull key authorizes this Craft CMS plugin to retrieve channel data.",
  pullKeyUsage:
    "The key is stored on this Craft CMS site for secure synchronization.",
  pullFrequency:
    "The Craft CMS plugin checks for disclosure updates every 45 minutes.",
  pushKeyIntro:
    "The push credential belongs to this specific Craft CMS installation.",
  pushEndpointIntro:
    "vera[tag] sends signed updates to this Craft CMS site at the URL below.",
  removeSuccess:
    "The connection was removed from this Craft CMS plugin and vera[tag].",
  removePartialSuccess:
    "Local Craft CMS data was removed, but vera[tag] did not confirm remote removal.",
  removeFailure:
    "The connection could not be removed from this Craft CMS plugin.",
  removeDescription:
    "Remove the connection between this Craft CMS site and vera[tag].",
  removeLocalDataWarning:
    "All locally stored disclosures and API credentials on this Craft CMS site will be deleted.",
  removeResetWarning:
    "This Craft CMS plugin returns to its initial setup state.",
  removeBackendScopeWarning:
    "This action does not delete content from the vera[tag] platform.",
  removeReconnectHint: "To reconnect, configure this Craft CMS plugin again.",
  verificationAdminAccess: "Confirm that you administer the Craft CMS site.",
  verificationConnectionIntro:
    "vera[tag] verifies that you control this Craft CMS site.",
  verificationFileCreation:
    "The Craft CMS plugin serves the configured verification token under the well-known URL.",
  verificationAdminAccessReminder:
    "This verifies administrative control of the Craft CMS site.",
  languageSitePreferred:
    "Site-preferred serves disclosures using the active Craft CMS site language.",
  languageFallback:
    "The fallback language is used when the Craft CMS site language has no complete disclosure.",
  latestPullIntro:
    "The Craft CMS plugin regularly retrieves disclosures from vera[tag].",
  latestPullConfigureKey:
    "Configure a pull synchronization API key for this Craft CMS plugin.",
  latestPullNextRun:
    "The next scheduled pull for the Craft CMS plugin is shown below.",
  latestPushIntro:
    "Signed updates to this Craft CMS plugin are recorded below.",
  hostCurrentTimeLabel: "Current Craft CMS Time",
  hostRunnerDisabledLabel: "Craft CMS recurring command unavailable",
};
