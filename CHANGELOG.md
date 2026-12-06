# Changelog

## [0.3.0](https://github.com/smededwards/effemeral.fm/compare/v0.2.0...v0.3.0) (2026-12-06)

### Features

- Complete the Candlemass playlist-first workflow.
- Add persistent Effemeral album playlists, catalogue filtering, discovery, review, and explicit Spotify sync.
- Preserve Spotify-only tracks and make playlist reconciliation safer and reviewable.
- Refactor playlist, dashboard, catalogue, recommendation, and Spotify sync responsibilities into focused boundaries.

### Bug Fixes

- Improve Spotify fallback search, album ordering, sync recovery, and quota protection.
- Keep provider data reconciliation and source ownership explicit during imports.

## [0.2.0](https://github.com/smededwards/effemeral.fm/compare/v0.1.0...v0.2.0) (2026-11-20)


### Features

* add catalogue search and selection ([10fdb2a](https://github.com/smededwards/effemeral.fm/commit/10fdb2acbabfec5b4ebd18d6418a795d7a4d5fd5))
* add catalogue search and selection ([#46](https://github.com/smededwards/effemeral.fm/issues/46)) ([bb80891](https://github.com/smededwards/effemeral.fm/commit/bb80891586c26f8f0ad624982cffe7d8cff827d1))
* add Last.fm import status and retries ([75ac132](https://github.com/smededwards/effemeral.fm/commit/75ac132e926085321b0807806e5d600c2a993034))
* add manual album completion overrides ([ff29a4d](https://github.com/smededwards/effemeral.fm/commit/ff29a4dae37e9af40e1688833f37255b414732b9))
* add manual album completion overrides ([#18](https://github.com/smededwards/effemeral.fm/issues/18)) ([442d9bb](https://github.com/smededwards/effemeral.fm/commit/442d9bb3ed4ea47cce3af8ab24ae98589bb104f8))
* add manual Last.fm import prototype ([deee10d](https://github.com/smededwards/effemeral.fm/commit/deee10d2ec3a8638b87a2fe74b38f12dbb334717))
* add manual Last.fm import prototype ([#2](https://github.com/smededwards/effemeral.fm/issues/2)) ([68a5775](https://github.com/smededwards/effemeral.fm/commit/68a57758df7f3d0f02e40f28e67decfe64cf8751))
* add recommendation review page ([949d0cf](https://github.com/smededwards/effemeral.fm/commit/949d0cf27fffbf1bc35eb90e7d8fa1da78a2677f))
* add recommendation review page ([#32](https://github.com/smededwards/effemeral.fm/issues/32)) ([8825237](https://github.com/smededwards/effemeral.fm/commit/882523740bb5d3120437ffcf836cc6127092efb3))
* add saved albums to recommendation drafts ([4f27eb3](https://github.com/smededwards/effemeral.fm/commit/4f27eb3986bb50e6e21419026d83ec95369e5b0e))
* add saved albums to recommendation drafts ([#28](https://github.com/smededwards/effemeral.fm/issues/28)) ([51e8b99](https://github.com/smededwards/effemeral.fm/commit/51e8b99281c6b9f6a664ba1bf2723b35408689b5))
* add Spotify authentication ([2d17dd1](https://github.com/smededwards/effemeral.fm/commit/2d17dd1b729f6475ab527428fa74678b85108d7d))
* add Spotify authentication ([#14](https://github.com/smededwards/effemeral.fm/issues/14)) ([1df6c5a](https://github.com/smededwards/effemeral.fm/commit/1df6c5a839009db593d1a7db9bc32d6db62519ac))
* audit draft albums against playlists ([009906a](https://github.com/smededwards/effemeral.fm/commit/009906aaccb7adc07da3af9c6cb871711449c474))
* audit draft albums against playlists ([#34](https://github.com/smededwards/effemeral.fm/issues/34)) ([a725d70](https://github.com/smededwards/effemeral.fm/commit/a725d70558a5227ee1de5ce3666d574af9e8371e))
* complete artist discography drafts ([b0028b4](https://github.com/smededwards/effemeral.fm/commit/b0028b4985a1abe7b37df844153899ddedb6033d))
* complete artist discography drafts ([#51](https://github.com/smededwards/effemeral.fm/issues/51)) ([0826f84](https://github.com/smededwards/effemeral.fm/commit/0826f8460ea9d2e86c0e01cb460e9d454c41efa1))
* complete Baroness milestone ([#58](https://github.com/smededwards/effemeral.fm/issues/58)) ([8beafd3](https://github.com/smededwards/effemeral.fm/commit/8beafd3b69a1f0974c6687a93681c9a0ce190e71))
* complete discovery recommendation criteria ([#49](https://github.com/smededwards/effemeral.fm/issues/49)) ([2e6354b](https://github.com/smededwards/effemeral.fm/commit/2e6354b734fe398e464b124f0f54fb8ea9ba19bc))
* create manual album playlist drafts ([ac8129e](https://github.com/smededwards/effemeral.fm/commit/ac8129ee20adad6c5cdc0f84deaca2ddeabd80b6))
* create manual album playlist drafts ([#30](https://github.com/smededwards/effemeral.fm/issues/30)) ([f54d095](https://github.com/smededwards/effemeral.fm/commit/f54d09577f1af115b53574b11d381897f4a96f43))
* enrich artists with spotify genres ([0901b5c](https://github.com/smededwards/effemeral.fm/commit/0901b5cf8235a9ddcadf955eae65a62d3f696e28))
* enrich artists with Spotify genres ([#41](https://github.com/smededwards/effemeral.fm/issues/41)) ([69af5de](https://github.com/smededwards/effemeral.fm/commit/69af5de40949b9e0b3b4de3af126d41629a3b48a))
* explain discovery recommendation matches ([3e53036](https://github.com/smededwards/effemeral.fm/commit/3e530368fdfb8e6a42ca2f2b5fd10d00b399917e))
* generate artist discography drafts ([d10e65a](https://github.com/smededwards/effemeral.fm/commit/d10e65af0da1060bb42f5978a2f1682611a19f70))
* generate artist discography drafts ([#48](https://github.com/smededwards/effemeral.fm/issues/48)) ([e65f12b](https://github.com/smededwards/effemeral.fm/commit/e65f12bac0634746b3b0665ea1bc86c00d3bd2b9))
* generate catalogue discovery drafts ([0137f52](https://github.com/smededwards/effemeral.fm/commit/0137f5204920ce0ebd9f34b9d3d6607e67199f1e))
* generate catalogue discovery drafts ([#47](https://github.com/smededwards/effemeral.fm/issues/47)) ([e18e704](https://github.com/smededwards/effemeral.fm/commit/e18e704d17de904b2e238a32256698e89e229de0))
* generate draft album recommendations ([4d3863f](https://github.com/smededwards/effemeral.fm/commit/4d3863fe66c09cebede453fde3f9852b02fe64ba))
* generate draft album recommendations ([#19](https://github.com/smededwards/effemeral.fm/issues/19)) ([221c95f](https://github.com/smededwards/effemeral.fm/commit/221c95f2bca7ed4b8a3c69fc75fb63e0b167bea3)), closes [#9](https://github.com/smededwards/effemeral.fm/issues/9)
* harden Spotify recommendation sync ([8e9dc61](https://github.com/smededwards/effemeral.fm/commit/8e9dc611d9c1cc499a10bcbd470640710d1e1346))
* harden Spotify recommendation sync ([#33](https://github.com/smededwards/effemeral.fm/issues/33)) ([8d7a6ba](https://github.com/smededwards/effemeral.fm/commit/8d7a6baadd4b12fe0185ab81fc11113e3b456480))
* import complete spotify album tracks ([529df26](https://github.com/smededwards/effemeral.fm/commit/529df261c76135d018617b9570ade75a23033ca1))
* import complete Spotify album tracks ([#42](https://github.com/smededwards/effemeral.fm/issues/42)) ([a4f371e](https://github.com/smededwards/effemeral.fm/commit/a4f371eea8694b7b3b472fe28ac6fb261b1a1098))
* import filtered Last.fm genres ([75033f8](https://github.com/smededwards/effemeral.fm/commit/75033f820d73bbe71e717d7d31a3ab86c464208a))
* import filtered Last.fm genres ([#52](https://github.com/smededwards/effemeral.fm/issues/52)) ([2d4fdf1](https://github.com/smededwards/effemeral.fm/commit/2d4fdf139808a3ca77e75c4c44a2e6b1aba9c961))
* import Spotify liked tracks ([82db127](https://github.com/smededwards/effemeral.fm/commit/82db127bea3355e70e8dce7b3633a6e6e77212f4))
* import Spotify liked tracks ([#53](https://github.com/smededwards/effemeral.fm/issues/53)) ([4f338d6](https://github.com/smededwards/effemeral.fm/commit/4f338d678069bbd7df6ede7591c615744e0b2033))
* import spotify playlists for audit ([2dfaa0a](https://github.com/smededwards/effemeral.fm/commit/2dfaa0a99f780d785787d25894cc17bac5de3788))
* import Spotify playlists for audit ([#26](https://github.com/smededwards/effemeral.fm/issues/26)) ([bf2a084](https://github.com/smededwards/effemeral.fm/commit/bf2a084e06e0e37ebc991054bfc41af4aedd0a6f))
* import Spotify saved albums ([52ba288](https://github.com/smededwards/effemeral.fm/commit/52ba288d7d0c3be3f53b16032734202efd5c1a1b))
* import Spotify saved albums ([#13](https://github.com/smededwards/effemeral.fm/issues/13)) ([861eca1](https://github.com/smededwards/effemeral.fm/commit/861eca1fbedffbf2331ef01b4b73d1e7bd7b3480))
* improve saved album selection ([2fb3238](https://github.com/smededwards/effemeral.fm/commit/2fb3238637fffb92a6cb217145db8f7d3a629192))
* improve saved album selection ([#31](https://github.com/smededwards/effemeral.fm/issues/31)) ([3564c41](https://github.com/smededwards/effemeral.fm/commit/3564c41d18387400f949b30b84df443ed4746cba))
* lastfm import status ([#12](https://github.com/smededwards/effemeral.fm/issues/12)) ([9cbe60c](https://github.com/smededwards/effemeral.fm/commit/9cbe60c1f663ab0728dcd9c236ad9c67ddd30924))
* make catalogue discovery the primary workflow ([3594207](https://github.com/smededwards/effemeral.fm/commit/35942071b2ca5282a1b549ffaa0c617fe96320c6))
* make catalogue discovery the primary workflow ([#50](https://github.com/smededwards/effemeral.fm/issues/50)) ([114e077](https://github.com/smededwards/effemeral.fm/commit/114e077ce6033865a87bdbbd5b86e382b4faa58d))
* normalize imported music catalog ([8199a15](https://github.com/smededwards/effemeral.fm/commit/8199a157c81c7831f749b17cc071d97e37036682))
* normalize imported music catalog ([#25](https://github.com/smededwards/effemeral.fm/issues/25)) ([123d502](https://github.com/smededwards/effemeral.fm/commit/123d50254f414f7fd54bb8bd7e5425cab8eb7320))
* organise application page routing ([be813e6](https://github.com/smededwards/effemeral.fm/commit/be813e6373d5d151496842fb572b1e1bf9623c08))
* organise application page routing ([#55](https://github.com/smededwards/effemeral.fm/issues/55)) ([3b7a32f](https://github.com/smededwards/effemeral.fm/commit/3b7a32fb37589f6690ab6762120a277a4375a44e))
* refresh application interface ([0c3a05f](https://github.com/smededwards/effemeral.fm/commit/0c3a05f652652f32a932952099bae98c1d85167f))
* refresh application interface ([#57](https://github.com/smededwards/effemeral.fm/issues/57)) ([715fb43](https://github.com/smededwards/effemeral.fm/commit/715fb436a53e93d1aa8ffa7cec4c27e1c6e0bfcb))
* remove albums from recommendation drafts ([c116cd6](https://github.com/smededwards/effemeral.fm/commit/c116cd6ded3ddc73cd3ddb02ef763b1d21c7a781))
* remove albums from recommendation drafts ([#29](https://github.com/smededwards/effemeral.fm/issues/29)) ([e0c7007](https://github.com/smededwards/effemeral.fm/commit/e0c7007ef86746ef119232518cd7e63b942f3117))
* review and reorder draft albums ([82d88f5](https://github.com/smededwards/effemeral.fm/commit/82d88f5f2ef93b9adb042ddbc0597ea12c7ef677))
* review and reorder draft albums ([#20](https://github.com/smededwards/effemeral.fm/issues/20)) ([e909ac7](https://github.com/smededwards/effemeral.fm/commit/e909ac796837ba606e26cdb5c01efa93be731b33))
* show imported Spotify albums ([ed7dc1d](https://github.com/smededwards/effemeral.fm/commit/ed7dc1d725d55195f1ac11fe0be8707e5d6228f6))
* show imported Spotify albums ([#15](https://github.com/smededwards/effemeral.fm/issues/15)) ([21873aa](https://github.com/smededwards/effemeral.fm/commit/21873aacbe0ab03377db8a7a05debb1e5250a251))
* show Last.fm artist and album summaries ([1db19a3](https://github.com/smededwards/effemeral.fm/commit/1db19a33436698029e2f79d361bf622e6e6432b5))
* show Last.fm artist and album summaries ([#16](https://github.com/smededwards/effemeral.fm/issues/16)) ([a1781f8](https://github.com/smededwards/effemeral.fm/commit/a1781f8a0d95918403f3bf369db2d6e6095f7f1e))
* sync approved albums to Spotify ([da2ac52](https://github.com/smededwards/effemeral.fm/commit/da2ac524637a8a125e2df79d340963d8e1c0703c))
* sync approved albums to Spotify ([#21](https://github.com/smededwards/effemeral.fm/issues/21)) ([2c4f961](https://github.com/smededwards/effemeral.fm/commit/2c4f96101260a31791ea88d6b7fec86774831a50)), closes [#11](https://github.com/smededwards/effemeral.fm/issues/11)
* track incomplete Spotify albums ([c2ca5e7](https://github.com/smededwards/effemeral.fm/commit/c2ca5e7c792d54abaa589042cb8fe1f41ec1b76b))
* track incomplete Spotify albums ([#17](https://github.com/smededwards/effemeral.fm/issues/17)) ([d254252](https://github.com/smededwards/effemeral.fm/commit/d254252c3b53d2c1b40d6d95efdcfc2e36e5a602))
* use canonical albums for recommendations ([ce5dcd8](https://github.com/smededwards/effemeral.fm/commit/ce5dcd8a2743bc4642d8d9f7b7cc71736f8facbc))
* use canonical albums for recommendations ([#27](https://github.com/smededwards/effemeral.fm/issues/27)) ([62125c8](https://github.com/smededwards/effemeral.fm/commit/62125c8c5d00067a9158ed9de00e81535195c75c))


### Bug Fixes

* **build:** lock dependencies to PHP 8.3 ([bd7f064](https://github.com/smededwards/effemeral.fm/commit/bd7f0649d591218f8cf01c24511ef1ec7a6f75cf))
* **ci:** quote Last.fm user agent ([7615f9a](https://github.com/smededwards/effemeral.fm/commit/7615f9a3185c4eed1fd62b3670aa97efbd6e3191))
* make local Docker runtime proxy compatible ([9d6a9e1](https://github.com/smededwards/effemeral.fm/commit/9d6a9e12a0f3d27b47f3c2fea5d7dda7e1f3e32a))
* make local Docker runtime proxy compatible ([#23](https://github.com/smededwards/effemeral.fm/issues/23)) ([e7b8dcb](https://github.com/smededwards/effemeral.fm/commit/e7b8dcb70505e7caac8a1ec2dbda01ca1daf4260)), closes [#3](https://github.com/smededwards/effemeral.fm/issues/3)
* name recommendation indexes ([6e399e2](https://github.com/smededwards/effemeral.fm/commit/6e399e2824f77d8acc96ea9358d81955789dd70b))
* preserve playlist items on failed import ([c8ed228](https://github.com/smededwards/effemeral.fm/commit/c8ed228330d303d82d58061d826dc613ec548a59))
* preserve playlist items on failed import ([#44](https://github.com/smededwards/effemeral.fm/issues/44)) ([b04a6a6](https://github.com/smededwards/effemeral.fm/commit/b04a6a6e172036fc37c420cd34d9f212250ea74f))
* quote Spotify OAuth scopes ([a4ece97](https://github.com/smededwards/effemeral.fm/commit/a4ece97601b43a09846e6365dde2c50716e034cc))
* remove mobile navigation cutoff ([7677e15](https://github.com/smededwards/effemeral.fm/commit/7677e15859702e18018ccee48011e1c4ae2b08f7))
* retry provider rate limits ([e46017e](https://github.com/smededwards/effemeral.fm/commit/e46017e4eb78d0e5fbec0e5fa6a653211b6615d7))
* retry provider rate limits ([#45](https://github.com/smededwards/effemeral.fm/issues/45)) ([28cc529](https://github.com/smededwards/effemeral.fm/commit/28cc529087e4f08ab73c0035428d9fb635c5419b))
* run Last.fm imports from Docker queue ([c1beb78](https://github.com/smededwards/effemeral.fm/commit/c1beb78927d23293b98704e84fffefd6a508733b))
* run Last.fm imports from Docker queue ([#22](https://github.com/smededwards/effemeral.fm/issues/22)) ([2101ce4](https://github.com/smededwards/effemeral.fm/commit/2101ce40e972a6b030e007de438b509005fc5de0)), closes [#3](https://github.com/smededwards/effemeral.fm/issues/3)
* show import completion time ([8cc8a9a](https://github.com/smededwards/effemeral.fm/commit/8cc8a9acb913c91599d758f888cb947d63f5e4e6))
* trust forwarded HTTPS requests ([f88b52d](https://github.com/smededwards/effemeral.fm/commit/f88b52db05a31c5bf4c712eb82023faa8f34bf41))
* trust forwarded HTTPS requests ([#24](https://github.com/smededwards/effemeral.fm/issues/24)) ([eb38399](https://github.com/smededwards/effemeral.fm/commit/eb3839946506614f24f12a9bfd7f6fed093bc543)), closes [#3](https://github.com/smededwards/effemeral.fm/issues/3)
