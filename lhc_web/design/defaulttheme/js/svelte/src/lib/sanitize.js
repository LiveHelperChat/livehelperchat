const list = (names) => new Set(names.split(','));

const ELEMENTS = list(
    'a,abbr,acronym,address,area,article,aside,b,bdi,bdo,big,blockquote,br,caption,center,cite,code,col,colgroup,dd,del,dfn,dir,div,dl,dt,em,figcaption,figure,font,footer,h1,h2,h3,h4,h5,h6,header,hgroup,hr,i,img,ins,kbd,label,li,map,mark,menu,nav,ol,p,pre,q,rp,rt,ruby,s,samp,section,small,span,strike,strong,sub,sup,table,tbody,td,tfoot,th,thead,time,tr,tt,u,ul,var,wbr'
);

/** Dropped together with what is inside, other unknown elements leave their content. */
const DROPPED = list('script,style,iframe,object,embed,template,noscript,svg,math');

const ATTRIBUTES = list(
    'abbr,align,alt,bgcolor,border,cellpadding,cellspacing,class,color,cols,colspan,coords,datetime,dir,height,hreflang,hspace,lang,nowrap,rel,rows,rowspan,rules,scope,shape,size,span,start,summary,tabindex,target,title,type,valign,value,vspace,width'
);

const LINKS = list('background,cite,href,longdesc,src');

const isSafeLink = (value) => /^\s*(?:(?:https?|ftp|mailto|tel|sms):|data:image\/(?:png|jpe?g|gif|webp);|[^:]*$|[^:]*[/?#])/i.test(value);

/** HTML without scripts, styles, forms, embedded documents and event handlers. */
export function sanitizeHTML(html) {
    // Taken before there is any HTML in the document. In Safari `document.body` of a document with
    // <iframe name="body"> is that iframe, and its content would be returned without being checked.
    const { body } = document.implementation.createHTMLDocument('');
    body.innerHTML = html;

    [...body.querySelectorAll('*')].forEach((element) => {
        const name = element.localName;
        if (DROPPED.has(name)) {
            element.remove();
        } else if (!ELEMENTS.has(name)) {
            element.replaceWith(...element.childNodes);
        } else {
            [...element.attributes].forEach((attribute) => {
                if (!ATTRIBUTES.has(attribute.name) && !(LINKS.has(attribute.name) && isSafeLink(attribute.value))) {
                    element.removeAttribute(attribute.name);
                }
            });
        }
    });

    return body.innerHTML;
}
