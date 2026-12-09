# External Image Banks

Choose providers in the plugin setup page. Unsplash requires an application
access key before it can be enabled.

## Unsplash

Enter the Unsplash application access key in the plugin setup and enable
Unsplash. A single application key is used by the ResourceSpace installation;
users do not need their own keys. Apply for production access with Unsplash
before deploying the integration to users.

Previews use Unsplash's image URLs and display photographer credits. Open a
result to download the photo from its Unsplash page. Unsplash requires
hotlinking and asks applications that host copies to contact its API team for
an alternative arrangement. This provider does not create local resources.

- [Unsplash API documentation](https://unsplash.com/documentation)
- [Unsplash hotlinking guidelines](https://help.unsplash.com/en/articles/2511271-guideline-hotlinking-images)

## Openverse

Openverse is selected by default when there is no saved provider selection.
Basic search does not require an API key. Results
include creator and licence links where available. Search covers multiple
sources. ResourceSpace can import JPEG, PNG and WebP images from Wikimedia
Commons for which Openverse supplies a Creative Commons licence or public
domain mark. Open other results on Openverse to visit their source.
Use the **Wikimedia Commons (supports import)** source filter to find these
images, then select **Import** on a supported result.

Imports use the Openverse title and fill empty Caption, Credit and Notes fields
with the description, creator and source attribution where available. Openverse
tags are added to Keywords when it is a dynamic keyword field. These fields must
be available and editable on the imported resource.

Check the source record for any additional reuse conditions. Openverse indexes
licence information provided by its sources.

## Licence records

With License Manager enabled, new imports record the Pixabay Content License,
the licence and attribution supplied by Openverse for an eligible Commons image,
or the licence records available from a connected ResourceSpace installation.
Remote ResourceSpace attachments are not copied. Sources whose download takes
place on their own site, such as Unsplash and Shutterstock, create no local
resource or licence record.
